"""
Simulador para demonstração.

Os robôs desta pasta fazem ping em equipamentos reais. Como os IPs do banco
fictício não existem, este script imita os robôs: a cada ciclo derruba ou
recupera alguns equipamentos e grava o histórico do mesmo jeito.

Uso:
    python simulador.py              ciclos de 30 segundos
    python simulador.py --uma-vez    executa só um ciclo
"""
import random
import sys
import time
from datetime import datetime
from pathlib import Path

import pymysql

INTERVALO_SEGUNDOS = 30
CHANCE_CAIR = 0.02
CHANCE_VOLTAR = 0.35

# categoria: (tabela, coluna do IP, coluna do status, filtro, grava última verificação)
CATEGORIAS = {
    "AP": ("aps", "IP", "STATUS", "", False),
    "COLETOR": ("coletores", "ip", "status", "", False),
    "ZEBRA": ("impressoras_zebra", "ip", "status", "", True),
    "DISPOSITIVO": ("dispositivos", "ip", "status", "", True),
    "RAMAL": ("ramais", "ip", "status", "WHERE tipo = 'IP'", True),
}


def carregar_env():
    linhas = (Path(__file__).resolve().parent.parent / ".env").read_text(encoding="utf-8-sig").splitlines()
    pares = (linha.split("=", 1) for linha in linhas if "=" in linha and not linha.lstrip().startswith("#"))
    return {chave.strip(): valor.strip().strip("\"'") for chave, valor in pares}


def sortear_status(atual):
    if atual == "ONLINE":
        return "OFFLINE" if random.random() < CHANCE_CAIR else "ONLINE"
    return "ONLINE" if atual != "OFFLINE" or random.random() < CHANCE_VOLTAR else "OFFLINE"


def executar_ciclo(env):
    conexao = pymysql.connect(
        host=env["DB_HOST"], port=int(env["DB_PORT"]), user=env["DB_USER"],
        password=env["DB_PASS"], database=env["DB_NAME"], charset="utf8mb4",
        init_command="SET time_zone = '-03:00'",
    )
    mudancas = 0
    with conexao, conexao.cursor() as cursor:
        for categoria, (tabela, col_ip, col_status, filtro, verifica) in CATEGORIAS.items():
            cursor.execute(f"SELECT `{col_ip}`, UPPER(`{col_status}`) FROM `{tabela}` {filtro}")
            for ip, atual in cursor.fetchall():
                if not ip or atual == "DESATIVADO":
                    continue
                novo = sortear_status(atual)
                extra = ", ultima_verificacao = NOW()" if verifica else ""
                cursor.execute(f"UPDATE `{tabela}` SET `{col_status}` = %s{extra} WHERE `{col_ip}` = %s", (novo, ip))
                if novo != atual:
                    mudancas += 1
                    cursor.execute(
                        "INSERT INTO historico_monitoramento (categoria, ip, status, data_hora) VALUES (%s, %s, %s, NOW())",
                        (categoria, ip, novo),
                    )
                    print(f"  {categoria:<12} {ip:<15} {atual} -> {novo}")
            cursor.execute(
                "INSERT INTO controle_monitoramento (categoria, ultima_coleta) VALUES (%s, NOW()) "
                "ON DUPLICATE KEY UPDATE ultima_coleta = NOW()",
                (categoria,),
            )
        conexao.commit()
    print(f"[{datetime.now():%H:%M:%S}] ciclo concluído, {mudancas} mudança(s)")


def main():
    env = carregar_env()
    try:
        while True:
            executar_ciclo(env)
            if "--uma-vez" in sys.argv:
                break
            time.sleep(INTERVALO_SEGUNDOS)
    except KeyboardInterrupt:
        print("Simulador encerrado.")


if __name__ == "__main__":
    main()

from pathlib import Path
from datetime import datetime
import subprocess
import time
import pymysql


# =========================================================
# CONFIGURACOES
# =========================================================

INTERVALO_SEGUNDOS = 30
TENTATIVAS_PING = 3


# =========================================================
# CAMINHOS DO PROJETO
# =========================================================

PASTA_SCRIPT = Path(__file__).resolve().parent
PASTA_RAIZ = PASTA_SCRIPT.parent
ARQUIVO_ENV = PASTA_RAIZ / ".env"


# =========================================================
# CARREGA O ARQUIVO .ENV
# =========================================================

def carregar_env(caminho):

    dados = {}

    if not caminho.exists():
        raise FileNotFoundError(
            f"Arquivo .env nao encontrado em: {caminho}"
        )

    with open(caminho, "r", encoding="utf-8") as arquivo:

        for linha in arquivo:

            linha = linha.strip()

            if not linha or linha.startswith("#"):
                continue

            if "=" in linha:

                chave, valor = linha.split("=", 1)

                chave = chave.strip()
                valor = valor.strip().strip('"').strip("'")

                dados[chave] = valor

    return dados


# =========================================================
# TESTA O PING
# =========================================================

def testar_ping(ip, tentativas=TENTATIVAS_PING):

    if not ip:
        return False

    ip = str(ip).strip()

    if not ip:
        return False

    for tentativa in range(tentativas):

        resultado = subprocess.run(
            ["ping", "-n", "1", "-w", "1000", ip],
            stdout=subprocess.PIPE,
            creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0),
            stderr=subprocess.STDOUT
        )

        saida = resultado.stdout.upper()

        # Uma resposta real de ping no Windows contem TTL=.
        if b"TTL=" in saida:
            return True

    return False


# =========================================================
# CARREGA CONFIGURACOES DO BANCO
# =========================================================

env = carregar_env(ARQUIVO_ENV)


# =========================================================
# CONEXAO COM O BANCO
# =========================================================

def criar_conexao():

    return pymysql.connect(
        host=env["DB_HOST"],
        port=int(env["DB_PORT"]),
        user=env["DB_USER"],
        password=env["DB_PASS"],
        database=env["DB_NAME"],
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor
    )


# =========================================================
# REGISTRA HISTORICO DE DISPONIBILIDADE
# =========================================================

def registrar_historico(cursor, categoria, ip, status, data_hora):

    cursor.execute(
        """
        SELECT status
        FROM historico_monitoramento
        WHERE categoria = %s
          AND ip = %s
        ORDER BY data_hora DESC, id DESC
        LIMIT 1
        """,
        (categoria, ip)
    )

    ultimo_registro = cursor.fetchone()

    # Registra somente o estado inicial ou mudanca de status.
    if ultimo_registro is None or ultimo_registro["status"] != status:

        cursor.execute(
            """
            INSERT INTO historico_monitoramento (
                categoria,
                ip,
                status,
                data_hora
            )
            VALUES (%s, %s, %s, %s)
            """,
            (categoria, ip, status, data_hora)
        )

        return True

    return False


# =========================================================
# EXECUTA UM CICLO DE MONITORAMENTO
# =========================================================

def executar_ciclo():

    conexao = None

    alterados = 0
    historicos = 0
    ignorados = 0
    online = 0
    offline = 0

    try:

        conexao = criar_conexao()

        with conexao.cursor() as cursor:

            cursor.execute(
                """
                SELECT
                    id,
                    numero_coletor,
                    ip,
                    status
                FROM coletores
                ORDER BY id ASC
                """
            )

            coletores = cursor.fetchall()

            print("=" * 100)
            print(
                "MONITORAMENTO DE COLETORES - "
                f"{datetime.now():%d/%m/%Y %H:%M:%S}"
            )
            print("=" * 100)
            print()
            print("[OK] Banco conectado.")
            print(f"[OK] Coletores encontrados: {len(coletores)}")
            print()

            for coletor in coletores:

                ip = coletor["ip"]

                status_banco = str(
                    coletor["status"] or ""
                ).upper().strip()

                # Nao altera registros sem IP cadastrado.
                if not ip or not str(ip).strip():

                    print(
                        f"ID {coletor['id']:>2} | "
                        f"Coletor {str(coletor['numero_coletor']):>3} | "
                        f"IP: {'SEM IP':<15} | "
                        f"Banco: {status_banco:<7} | "
                        f"IGNORADO"
                    )

                    ignorados += 1
                    continue

                # Executa o ping.
                respondeu = testar_ping(ip)

                status_ping = "ONLINE" if respondeu else "OFFLINE"

                data_verificacao = datetime.now()

                if respondeu:
                    online += 1
                else:
                    offline += 1

                # Atualiza o status somente quando houver mudanca.
                if status_banco == status_ping:

                    comparacao = "OK"

                else:

                    cursor.execute(
                        """
                        UPDATE coletores
                        SET status = %s
                        WHERE id = %s
                        """,
                        (
                            status_ping,
                            coletor["id"]
                        )
                    )

                    alterados += 1
                    comparacao = "ATUALIZADO"

                # Registra somente o estado inicial
                # ou uma mudanca de status.
                historico_gravado = registrar_historico(
                    cursor,
                    "COLETOR",
                    str(ip).strip(),
                    status_ping,
                    data_verificacao
                )

                if historico_gravado:

                    historicos += 1
                    comparacao += " | HISTORICO REGISTRADO"

                # Exibe o resultado individual.
                print(
                    f"ID {coletor['id']:>2} | "
                    f"Coletor {str(coletor['numero_coletor']):>3} | "
                    f"IP: {str(ip):<15} | "
                    f"Banco: {status_banco:<7} | "
                    f"Ping: {status_ping:<7} | "
                    f"{comparacao}"
                )

            # =====================================================
            # CONTROLE DA ULTIMA COLETA
            # =====================================================

            cursor.execute(
                """
                INSERT INTO controle_monitoramento (
                    categoria,
                    ultima_coleta
                )
                VALUES ('COLETOR', NOW())

                ON DUPLICATE KEY UPDATE
                    ultima_coleta = NOW()
                """
            )

            # Salva todas as alteracoes do ciclo.
            conexao.commit()

        # =========================================================
        # RESUMO DO CICLO
        # =========================================================

        print()
        print("=" * 100)
        print(f"[OK] Coletores ONLINE: {online}")
        print(f"[OK] Coletores OFFLINE: {offline}")
        print(f"[OK] Status atualizados: {alterados}")
        print(f"[OK] Novos eventos no historico: {historicos}")
        print(f"[OK] Equipamentos ignorados: {ignorados}")
        print("[OK] Controle da ultima coleta atualizado.")
        print(f"[OK] Proximo ciclo em {INTERVALO_SEGUNDOS} segundos.")
        print("=" * 100)
        print()

    except Exception as erro:

        if conexao is not None:

            try:
                conexao.rollback()

            except Exception:
                pass

        print()
        print(f"[ERRO] Falha durante o monitoramento: {erro}")
        print(f"[INFO] Nova tentativa em {INTERVALO_SEGUNDOS} segundos.")
        print()

    finally:

        if conexao is not None:

            try:
                conexao.close()

            except Exception:
                pass


# =========================================================
# LOOP CONTINUO
# =========================================================

def main():

    print("=" * 100)
    print("ROBO DE MONITORAMENTO DE COLETORES INICIADO")
    print(f"Intervalo entre ciclos: {INTERVALO_SEGUNDOS} segundos")
    print(f"Tentativas de ping: {TENTATIVAS_PING}")
    print("Para encerrar o robo, pressione CTRL+C.")
    print("=" * 100)
    print()

    try:

        while True:

            executar_ciclo()

            time.sleep(INTERVALO_SEGUNDOS)

    except KeyboardInterrupt:

        print()
        print("=" * 100)
        print("ROBO ENCERRADO PELO USUARIO.")
        print("=" * 100)


if __name__ == "__main__":
    main()

from pathlib import Path
from datetime import datetime
import subprocess
import time
from concurrent.futures import ThreadPoolExecutor
import pymysql
import pymysql.constants.CLIENT


# =========================================================
# CONFIGURACOES
# =========================================================

INTERVALO_SEGUNDOS = 30
TENTATIVAS_PING = 3

# Quanto tempo (em milissegundos) cada ping espera pela resposta.
# Telefone IP pode demorar para responder quando esta ocupado.
TIMEOUT_PING_MS = 2000

# Quantos ciclos SEGUIDOS sem responder para considerar OFFLINE.
# Uma falha isolada e ignorada; evita centenas de quedas falsas
# de um ramal que "pisca". Com 3 ciclos de 30s = ~1,5 minuto.
FALHAS_PARA_OFFLINE = 3

# Quantos ramais sao pingados ao mesmo tempo.
# Com 55 ramais, o ciclo fica em poucos segundos em vez de minutos.
PINGS_SIMULTANEOS = 16

CATEGORIA = "RAMAL"
TABELA = "ramais"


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

                dados[chave.strip()] = valor.strip().strip('"').strip("'")

    return dados


# =========================================================
# TESTA O PING
# =========================================================

def testar_ping(ip, tentativas=TENTATIVAS_PING):

    if not ip or not str(ip).strip():
        return False

    ip = str(ip).strip()

    for tentativa in range(tentativas):

        try:

            resultado = subprocess.run(
                ["ping", "-n", "1", "-w", str(TIMEOUT_PING_MS), ip],
                stdout=subprocess.PIPE,
                creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0),
                stderr=subprocess.STDOUT,
                timeout=5
            )

        except subprocess.TimeoutExpired:
            continue

        if b"TTL=" in resultado.stdout.upper():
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
        cursorclass=pymysql.cursors.DictCursor,
        # Faz o UPDATE informar as linhas ENCONTRADAS (e nao so as
        # alteradas), para saber se o IP ainda e o mesmo.
        client_flag=pymysql.constants.CLIENT.FOUND_ROWS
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
# CONTADOR DE FALHAS SEGUIDAS
# =========================================================

# Guarda, para cada IP, quantos ciclos seguidos ficou sem responder.
# Fica na memoria do robo: se o robo reiniciar, a contagem recomeca.
falhas_seguidas = {}


def decidir_status(ip, respondeu, status_banco):

    if respondeu:
        falhas_seguidas[ip] = 0
        return "ONLINE"

    falhas_seguidas[ip] = falhas_seguidas.get(ip, 0) + 1

    # Confirmado: varios ciclos seguidos sem resposta,
    # ou ramal novo/pendente (ainda sem status valido).
    if (falhas_seguidas[ip] >= FALHAS_PARA_OFFLINE
            or status_banco not in ("ONLINE", "OFFLINE")):
        return "OFFLINE"

    # Falha isolada: mantem o status atual ate confirmar.
    return status_banco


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
                f"""
                SELECT
                    id,
                    ramal,
                    ip,
                    usuario,
                    setor,
                    status
                FROM {TABELA}
                WHERE tipo = 'IP'
                ORDER BY CAST(ramal AS UNSIGNED) ASC
                """
            )

            ramais_ip = cursor.fetchall()

            # Pinga todos os ramais em paralelo antes de gravar.
            ips_validos = sorted({
                str(d["ip"]).strip() for d in ramais_ip
                if d["ip"] and str(d["ip"]).strip()
            })

            with ThreadPoolExecutor(max_workers=PINGS_SIMULTANEOS) as executor:
                respostas = dict(zip(ips_validos, executor.map(testar_ping, ips_validos)))

            print("=" * 100)
            print(
                "MONITORAMENTO DE RAMAIS - "
                f"{datetime.now():%d/%m/%Y %H:%M:%S}"
            )
            print("=" * 100)
            print()
            print("[OK] Banco conectado.")
            print(f"[OK] Ramais com IP encontrados: {len(ramais_ip)}")
            print()

            for item in ramais_ip:

                ip = item["ip"]

                status_banco = str(
                    item["status"] or "PENDENTE"
                ).upper().strip()

                # Ignora equipamentos sem IP cadastrado.
                if not ip or not str(ip).strip():

                    print(
                        f"ID {item['id']:>3} | "
                        f"IP: SEM IP | IGNORADO"
                    )

                    ignorados += 1
                    continue

                # Executa o ping.
                respondeu = respostas.get(str(ip).strip(), False)

                # So vira OFFLINE depois de varias falhas seguidas.
                status_ping = decidir_status(
                    str(ip).strip(),
                    respondeu,
                    status_banco
                )

                data_verificacao = datetime.now()

                if status_ping == "ONLINE":
                    online += 1
                else:
                    offline += 1

                # Compara o status atual com o resultado do ping.
                if status_banco == status_ping:

                    comparacao = "OK"

                else:

                    alterados += 1
                    comparacao = "ATUALIZADO"

                # Mostra quando o ramal falhou mas ainda nao foi confirmado.
                if not respondeu and status_ping == "ONLINE":
                    comparacao += (
                        f" | FALHA {falhas_seguidas[str(ip).strip()]}"
                        f"/{FALHAS_PARA_OFFLINE} (aguardando confirmar)"
                    )

                # Atualiza status e ultima verificacao mesmo sem mudanca.
                # O "AND ip" evita gravar se o IP foi editado na pagina
                # durante o ciclo.
                cursor.execute(
                    f"""
                    UPDATE {TABELA}
                    SET
                        status = %s,
                        ultima_verificacao = NOW()
                    WHERE id = %s
                      AND ip = %s
                    """,
                    (
                        status_ping,
                        item["id"],
                        ip
                    )
                )

                # Se o IP foi editado na pagina durante o ciclo,
                # o UPDATE nao encontra a linha: nao grava historico
                # com o IP antigo.
                if cursor.rowcount == 0:

                    print(
                        f"ID {item['id']:>3} | "
                        f"IP: {str(ip):<15} | "
                        f"IP ALTERADO DURANTE O CICLO - IGNORADO"
                    )

                    continue

                # Registra somente o estado inicial
                # ou uma mudanca de status.
                historico_gravado = registrar_historico(
                    cursor,
                    CATEGORIA,
                    str(ip).strip(),
                    status_ping,
                    data_verificacao
                )

                if historico_gravado:

                    historicos += 1
                    comparacao += " | HISTORICO REGISTRADO"

                # Exibe o resultado individual.
                print(
                    f"ID {item['id']:>3} | "
                    f"IP: {str(ip):<15} | "
                    f"Ramal {str(item['ramal']):<6} | "
                    f"{str(item['usuario'] or '-')[:20]:<20} | "
                    f"Banco: {status_banco:<8} | "
                    f"Ping: {status_ping:<8} | "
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
                VALUES (%s, NOW())

                ON DUPLICATE KEY UPDATE
                    ultima_coleta = NOW()
                """,
                (CATEGORIA,)
            )

            # Salva todas as alteracoes do ciclo.
            conexao.commit()

        # =========================================================
        # RESUMO DO CICLO
        # =========================================================

        print()
        print("=" * 100)
        print(f"[OK] Ramais ONLINE: {online}")
        print(f"[OK] Ramais OFFLINE: {offline}")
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
    print("ROBO DE MONITORAMENTO DE RAMAIS INICIADO")
    print(f"Intervalo entre ciclos: {INTERVALO_SEGUNDOS} segundos")
    print(f"Tentativas de ping: {TENTATIVAS_PING}")
    print(f"Espera por ping: {TIMEOUT_PING_MS} ms")
    print(f"Falhas seguidas para OFFLINE: {FALHAS_PARA_OFFLINE}")
    print(f"Pings simultaneos: {PINGS_SIMULTANEOS}")
    print("Para encerrar o robo, pressione CTRL+C.")
    print("=" * 100)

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
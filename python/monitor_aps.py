from pathlib import Path
from datetime import datetime
import ipaddress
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
ARQUIVO_ENV = PASTA_RAIZ / '.env'


# =========================================================
# CARREGA O ARQUIVO .ENV
# =========================================================

def carregar_env(caminho):

    if not caminho.exists():
        raise FileNotFoundError(
            f'Arquivo .env nao encontrado em: {caminho}'
        )

    dados = {}

    with open(caminho, 'r', encoding='utf-8-sig') as arquivo:

        for linha in arquivo:

            linha = linha.strip()

            if not linha or linha.startswith('#') or '=' not in linha:
                continue

            chave, valor = linha.split('=', 1)

            dados[chave.strip()] = valor.strip().strip('"').strip("'")

    return dados


# =========================================================
# TESTA O PING
# =========================================================

def testar_ping(ip, tentativas=TENTATIVAS_PING):

    try:
        endereco = str(ipaddress.ip_address(str(ip).strip()))

    except ValueError:
        return None

    for _ in range(tentativas):

        try:

            resultado = subprocess.run(
                ['ping', '-n', '1', '-w', '1000', endereco],
                stdout=subprocess.PIPE,
                creationflags=getattr(subprocess, "CREATE_NO_WINDOW", 0),
                stderr=subprocess.STDOUT,
                timeout=5,
                check=False,
            )

            if resultado.returncode == 0 and b'TTL=' in resultado.stdout.upper():
                return True

        except (OSError, subprocess.TimeoutExpired):
            pass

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
        connect_timeout=10,
        read_timeout=10,
        write_timeout=10,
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
    ignorados = 0
    historicos = 0

    try:

        conexao = criar_conexao()

        with conexao.cursor() as cursor:

            cursor.execute(
                """
                SELECT
                    IP,
                    LOCAL,
                    MODELO,
                    STATUS
                FROM aps
                ORDER BY LOCAL, IP
                """
            )

            aps = cursor.fetchall()

            print('=' * 95)
            print(f'MONITORAMENTO DE APS - {datetime.now():%d/%m/%Y %H:%M:%S}')
            print(f'[OK] Banco conectado | APs encontrados: {len(aps)}')
            print('=' * 95)

            # Evita repetir ping em IPs duplicados.
            ips_vistos = set()

            for ap in aps:

                ip = str(ap['IP'] or '').strip()
                local = str(ap['LOCAL'] or '').strip()
                status_banco = str(ap['STATUS'] or '').strip().upper()

                # Ignora equipamentos desativados.
                if status_banco == 'DESATIVADO':

                    print(
                        f'{local:<25} | '
                        f'{ip:<15} | '
                        f'DESATIVADO (ignorado)'
                    )

                    ignorados += 1
                    continue

                # Ignora IPs vazios ou duplicados.
                if not ip or ip in ips_vistos:

                    print(
                        f'{local:<25} | '
                        f'{ip or "SEM IP":<15} | '
                        f'IP vazio/duplicado (ignorado)'
                    )

                    ignorados += 1
                    continue

                ips_vistos.add(ip)

                # Executa o ping.
                respondeu = testar_ping(ip)

                if respondeu is None:

                    print(
                        f'{local:<25} | '
                        f'{ip:<15} | '
                        f'IP invalido (ignorado)'
                    )

                    ignorados += 1
                    continue

                status_ping = 'ONLINE' if respondeu else 'OFFLINE'

                data_verificacao = datetime.now()

                # Confirma que o equipamento continua cadastrado e ativo.
                cursor.execute(
                    """
                    SELECT STATUS
                    FROM aps
                    WHERE IP = %s
                    FOR UPDATE
                    """,
                    (ip,)
                )

                ap_atual = cursor.fetchone()

                if ap_atual is None:

                    ignorados += 1
                    continue

                status_banco = str(
                    ap_atual["STATUS"] or ""
                ).strip().upper()

                if status_banco == "DESATIVADO":

                    ignorados += 1
                    continue

                comparacao = "OK"

                # Atualiza o status somente quando houver alteracao.
                if status_banco != status_ping:

                    cursor.execute(
                        """
                        UPDATE aps
                        SET STATUS = %s
                        WHERE IP = %s
                          AND UPPER(
                              TRIM(COALESCE(STATUS, ''))
                          ) <> 'DESATIVADO'
                        """,
                        (status_ping, ip)
                    )

                    alterados += cursor.rowcount

                    comparacao = (
                        "ATUALIZADO" if cursor.rowcount else "IGNORADO"
                    )

                # Registra somente o estado inicial ou mudanca de status.
                historico_gravado = registrar_historico(
                    cursor,
                    "AP",
                    ip,
                    status_ping,
                    data_verificacao
                )

                if historico_gravado:

                    historicos += 1
                    comparacao += " | HISTORICO REGISTRADO"

                # Exibe o resultado individual do equipamento.
                print(
                    f'{local:<25} | '
                    f'{ip:<15} | '
                    f'Banco: {status_banco:<10} | '
                    f'Ping: {status_ping:<7} | '
                    f'{comparacao}'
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
                VALUES ('AP', NOW())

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
        print('=' * 95)
        print(f'[OK] Registros atualizados: {alterados}')
        print(f'[OK] Novos eventos no historico: {historicos}')
        print(f'[OK] Equipamentos ignorados: {ignorados}')
        print('[OK] Controle da ultima coleta atualizado.')
        print(f'[OK] Proximo ciclo em {INTERVALO_SEGUNDOS} segundos.')
        print('=' * 95)
        print()

    except Exception as erro:

        if conexao is not None:

            try:
                conexao.rollback()

            except Exception:
                pass

        print(f'[ERRO] {erro}')

    finally:

        if conexao is not None:
            conexao.close()


# =========================================================
# LOOP CONTINUO
# =========================================================

def main():

    print('=' * 95)
    print('ROBO DE MONITORAMENTO DE APS INICIADO')
    print(f'Intervalo entre ciclos: {INTERVALO_SEGUNDOS} segundos')
    print(f'Tentativas de ping: {TENTATIVAS_PING}')
    print('Para encerrar o robo, pressione CTRL+C.')
    print('=' * 95)

    try:

        while True:

            executar_ciclo()

            time.sleep(INTERVALO_SEGUNDOS)

    except KeyboardInterrupt:

        print('\nROBO DE APS ENCERRADO.')


if __name__ == '__main__':
    main()

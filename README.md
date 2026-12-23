# Monitoramento e Inventário de TI

Sistema web para a equipe de TI: inventário de equipamentos e monitoramento de disponibilidade da rede, com histórico de quedas e relatórios.

> Versão de demonstração: empresas, pessoas, equipamentos e IPs são fictícios.

![Dashboard de disponibilidade](docs/dashboard.png)

## O que faz

**Monitoramento**

- Central com coletores, access points, impressoras, controladores de acesso e ramais IP
- Robôs em Python que fazem ping e gravam cada mudança de estado
- Dashboard com quedas por hora, equipamentos oscilando e situação por categoria
- Análise individual: disponibilidade, tempo offline, linha do tempo e ocorrências
- Relatório em A4 para imprimir ou salvar em PDF

**Inventário**

- Máquinas, celulares, tablets e e-mails corporativos
- Filtros por coluna, setor, modelo e empresa
- Histórico de alterações de máquinas e celulares

![Central de monitoramento](docs/central.png)

![Análise de equipamento](docs/equipamento.png)

![Inventário de máquinas](docs/maquinas.png)

## Tecnologias

PHP 8, MySQL/MariaDB (PDO), Python 3, JavaScript, jQuery, Bootstrap e DataTables.

## Como rodar

1. Crie o banco e carregue os dados fictícios:

   ```bash
   mysql -u root -p < banco/estrutura.sql
   mysql -u root -p < banco/dados_ficticios.sql
   ```

2. Copie `.env.example` para `.env` e preencha com seu usuário e senha do banco.

3. Inicie o servidor:

   ```bash
   php -S localhost:8000
   ```

4. Em outro terminal, inicie o simulador:

   ```bash
   pip install -r requirements.txt
   python python/simulador.py
   ```

5. Abra <http://localhost:8000/central.php>.

O simulador imita os robôs, derrubando e recuperando equipamentos aleatoriamente. Sem ele, o dashboard passa a mostrar "Sem coleta" depois de alguns minutos.

## Robôs de monitoramento

Os scripts `monitor_*.py`, `monitorar_impressoras.py` e `coletor_dispositivos.py` fazem ping em equipamentos reais. Foram feitos para Windows e não devem rodar junto com o simulador.

## Limitações

- O ping confirma que o equipamento responde na rede, não que o serviço dele está funcionando.
- Não há tela de login. Não exponha na internet sem adicionar autenticação.
- As telas carregam bibliotecas pela internet (CDN).

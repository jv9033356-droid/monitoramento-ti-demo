SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS monitoramento_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE monitoramento_demo;

-- ========== Inventário ==========
CREATE TABLE maquinas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    colaborador VARCHAR(150), login_maquina VARCHAR(100), nome_maquina VARCHAR(100) NOT NULL,
    setor VARCHAR(100), ip_maquina VARCHAR(45), mac_maquina VARCHAR(20), modelo VARCHAR(100),
    socket_placa VARCHAR(50), gb_ddr VARCHAR(50), vel_memoria VARCHAR(50), tipo_armazenamento VARCHAR(50),
    tamanho_armazenamento VARCHAR(50), tem_placa_video VARCHAR(100), modelo_monitor VARCHAR(100),
    teclado_mouse VARCHAR(100), nobreak VARCHAR(100), email_maquina VARCHAR(150)
);
CREATE TABLE historico_maquinas (
    id INT AUTO_INCREMENT PRIMARY KEY, maquina_id INT NOT NULL, nome_maquina VARCHAR(100),
    colaborador_anterior VARCHAR(150), setor_anterior VARCHAR(100), login_maquina_anterior VARCHAR(100),
    ip_maquina_anterior VARCHAR(45), data_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (maquina_id)
);
CREATE TABLE celulares (
    id INT AUTO_INCREMENT PRIMARY KEY, colaborador VARCHAR(150) NOT NULL, numero VARCHAR(30) NOT NULL,
    email VARCHAR(150), imei1 VARCHAR(20), imei2 VARCHAR(20), modelo VARCHAR(100), setor VARCHAR(100), status VARCHAR(30)
);
CREATE TABLE historico_celulares (
    id INT AUTO_INCREMENT PRIMARY KEY, celular_id INT NOT NULL, colaborador_anterior VARCHAR(150), numero_anterior VARCHAR(30),
    setor_anterior VARCHAR(100), email_anterior VARCHAR(150), data_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (celular_id)
);
CREATE TABLE tablets (
    id INT AUTO_INCREMENT PRIMARY KEY, colaborador VARCHAR(150), numero_serie VARCHAR(100) NOT NULL UNIQUE,
    setor VARCHAR(100), email VARCHAR(150), imei1 VARCHAR(20), imei2 VARCHAR(20), modelo VARCHAR(100), status VARCHAR(30)
);
CREATE TABLE emails_corp (
    id INT AUTO_INCREMENT PRIMARY KEY, nome_colaborador VARCHAR(150) NOT NULL, email_corporativo VARCHAR(150) NOT NULL UNIQUE,
    setor VARCHAR(100), empresa VARCHAR(100), status VARCHAR(30)
);

-- ========== Equipamentos monitorados ==========
CREATE TABLE coletores (
    id INT AUTO_INCREMENT PRIMARY KEY, numero_coletor VARCHAR(30) NOT NULL, status VARCHAR(20), ip VARCHAR(45), mac VARCHAR(20),
    versao_coletor VARCHAR(50), setor VARCHAR(100), sistema_operacional VARCHAR(50), observacao TEXT
);
CREATE TABLE aps (
    `LOCAL` VARCHAR(100), `LOCAL FISICO2` VARCHAR(100), `NOME DO WI-FI` VARCHAR(100), `IP` VARCHAR(45) NOT NULL PRIMARY KEY,
    `MAC` VARCHAR(20), `LOGIN` VARCHAR(50), `MODELO` VARCHAR(100), `STATUS` VARCHAR(20)
);
CREATE TABLE impressoras_zebra (
    id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL UNIQUE, equipamento VARCHAR(100) NOT NULL, setor VARCHAR(100) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PENDENTE', ultima_verificacao DATETIME NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE dispositivos (
    id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL UNIQUE, equipamento VARCHAR(100) NOT NULL, setor VARCHAR(100) NOT NULL,
    modelo VARCHAR(50) NULL, firmware VARCHAR(30) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PENDENTE', ultima_verificacao DATETIME NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE ramais (
    id INT AUTO_INCREMENT PRIMARY KEY, ramal VARCHAR(10) NOT NULL UNIQUE, ip VARCHAR(45) NULL, tipo VARCHAR(20) NOT NULL,
    usuario VARCHAR(100) NULL, setor VARCHAR(100) NULL, status VARCHAR(20) NOT NULL DEFAULT 'PENDENTE', ultima_verificacao DATETIME NULL
);

-- ========== Histórico gravado pelos robôs ==========
CREATE TABLE historico_monitoramento (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, categoria VARCHAR(20) NOT NULL, ip VARCHAR(45) NOT NULL,
    status VARCHAR(20) NOT NULL, data_hora DATETIME NOT NULL, INDEX (categoria, ip, data_hora), INDEX (data_hora)
);
CREATE TABLE controle_monitoramento (categoria VARCHAR(20) PRIMARY KEY, ultima_coleta DATETIME NOT NULL);

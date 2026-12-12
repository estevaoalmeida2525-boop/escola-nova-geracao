
<?php

/**
 * =====================================================
 * ESCOLA NOVA GERAÇÃO
 * CONFIGURAÇÃO DE LIGAÇÃO À BASE DE DADOS
 * =====================================================
 */

// Dados da ligação
$host = 'localhost';
$dbname = 'escola_nova_geracao';
$username = 'root';
$password = '';

try {

    // Criar ligação PDO
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

} catch (PDOException $e) {

    // Guardar detalhes do erro no log do servidor
    error_log('Erro de ligação à base de dados: ' . $e->getMessage());

    // Mensagem apresentada ao utilizador
    http_response_code(500);

    exit('Erro: não foi possível estabelecer ligação à base de dados. Tente novamente mais tarde.');

}

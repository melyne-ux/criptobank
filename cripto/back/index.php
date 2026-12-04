<?php
require_once "config.php";

header("Content-Type: application/json; charset=utf-8");

function resposta($mensagem, $dados = [], $status = 200) {
    http_response_code($status);

    echo json_encode([
        "mensagem" => $mensagem,
        "dados" => $dados
    ]);

    exit;
}

$acao = $_POST["acao"] ?? $_GET["acao"] ?? "";

/* CADASTRO */

if ($acao === "cadastro") {

    $nome = trim($_POST["nome"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $telefone = trim($_POST["telefone"] ?? "");
    $cpf = trim($_POST["cpf"] ?? "");
    $cep = trim($_POST["cep"] ?? "");
    $estado = trim($_POST["estado"] ?? "");
    $cidade = trim($_POST["cidade"] ?? "");
    $rua = trim($_POST["rua"] ?? "");
    $bairro = trim($_POST["bairro"] ?? "");
    $numero = trim($_POST["numero"] ?? "");
    $senha = $_POST["senha"] ?? "";
    $moeda = $_POST["moeda"] ?? "BRL";

    if (
        $nome === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $cpf === "" ||
        $senha === "" ||
        !in_array($moeda, ["BRL", "USD"], true)
    ) {
        resposta("Preencha os campos corretamente.", [], 400);
    }

    try {
        $pdo->beginTransaction();

        $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

        $sql = "INSERT INTO Usuario
        (nome, email, telefone, cpf, cep, estado, cidade,
        rua, bairro, numero, senha_hash, email_confirmado)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, FALSE)";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            $nome, $email, $telefone, $cpf, $cep,
            $estado, $cidade, $rua, $bairro, $numero,
            $senhaHash
        ]);

        $idUsuario = $pdo->lastInsertId();

        $stmt = $pdo->prepare(
            "INSERT INTO Conta (id_usuario, saldo, moeda)
             VALUES (?, 0.00, ?)"
        );

        $stmt->execute([$idUsuario, $moeda]);

        $pdo->commit();

        resposta("Cadastro realizado. Confirme seu e-mail antes de negociar.");

    } catch (Exception $e) {
        $pdo->rollBack();
        resposta("Não foi possível realizar o cadastro. Verifique os dados.", [], 400);
    }
}

/* LOGIN */

if ($acao === "login") {

    $email = trim($_POST["email"] ?? "");
    $senha = $_POST["senha"] ?? "";

    $stmt = $pdo->prepare(
        "SELECT * FROM Usuario WHERE email = ?"
    );

    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($senha, $usuario["senha_hash"])) {
        resposta("E-mail ou senha incorretos.", [], 401);
    }
    if (!$usuario["email_confirmado"]) {
        resposta("Confirme seu e-mail antes de entrar.", [], 403);
    }
    session_regenerate_id(true);
    $_SESSION["id_usuario"] = $usuario["id_usuario"];
    $_SESSION["nome"] = $usuario["nome"];
   resposta("Login realizado com sucesso.");
}
if ($acao === "logout") {
    $_SESSION = [];
    session_destroy();
    resposta("Você saiu da sua conta.");
}
if ($acao === "criptomoedas") {
    $sql = "
        SELECT
            c.*,
            h.valor AS preco_atual
        FROM Criptomoeda c
        LEFT JOIN HistoricoPreco h
            ON h.id_historico = (
                SELECT MAX(h2.id_historico)
                FROM HistoricoPreco h2
                WHERE h2.id_criptomoeda = c.id_criptomoeda
            )
        ORDER BY c.nome
    ";
    $stmt = $pdo->query($sql);
    resposta("Criptomoedas encontradas.", $stmt->fetchAll());
}
if ($acao === "carteira") {
    if (!isset($_SESSION["id_usuario"])) {
        resposta("Faça login primeiro.", [], 401);
    }
    $stmt = $pdo->prepare("
        SELECT c.nome, c.id_criptomoeda, ca.quantidade
        FROM Carteira ca
        INNER JOIN Criptomoeda c
            ON ca.id_criptomoeda = c.id_criptomoeda
        WHERE ca.id_usuario = ?
    ");
    $stmt->execute([$_SESSION["id_usuario"]]);
    resposta("Carteira encontrada.", $stmt->fetchAll());
}
if ($acao === "historico") {
    if (!isset($_SESSION["id_usuario"])) {
        resposta("Faça login primeiro.", [], 401);
    }
    $stmt = $pdo->prepare("
        SELECT t.*
        FROM Transacao t
        INNER JOIN Conta c ON t.id_conta = c.id_conta
        WHERE c.id_usuario = ?
        ORDER BY t.data_hora DESC
    ");
    $stmt->execute([$_SESSION["id_usuario"]]);
    resposta("Histórico encontrado.", $stmt->fetchAll());
}
if ($acao === "comprar") {
    if (!isset($_SESSION["id_usuario"])) {
        resposta("Faça login primeiro.", [], 401);
    }
    $idUsuario = $_SESSION["id_usuario"];
    $idCripto = filter_input(INPUT_POST, "id_criptomoeda", FILTER_VALIDATE_INT);
    $quantidade = filter_input(INPUT_POST, "quantidade", FILTER_VALIDATE_FLOAT);

    if (!$idCripto || !$quantidade || $quantidade <= 0) {
        resposta("Informe uma quantidade válida.", [], 400);
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT email_confirmado FROM Usuario WHERE id_usuario = ?"
        );
        $stmt->execute([$idUsuario]);
        $usuario = $stmt->fetch();
        if (!$usuario || !$usuario["email_confirmado"]) {
            throw new Exception("Confirme seu e-mail antes de negociar.");
        }
        $stmt = $pdo->prepare(
            "SELECT * FROM Conta WHERE id_usuario = ? FOR UPDATE"
        );
        $stmt->execute([$idUsuario]);
        $conta = $stmt->fetch();
        if (!$conta) {
            throw new Exception("Conta não encontrada.");
        }
        $stmt = $pdo->prepare("
            SELECT valor
            FROM HistoricoPreco
            WHERE id_criptomoeda = ?
            ORDER BY data_hora DESC, id_historico DESC
            LIMIT 1
        ");
        $stmt->execute([$idCripto]);
        $preco = $stmt->fetch();
        if (!$preco) {
            throw new Exception("Preço não encontrado.");
        }
        $valorTotal = $quantidade * (float)$preco["valor"];
        if ($conta["saldo"] < $valorTotal) {
            throw new Exception("Saldo insuficiente.");
        }
        $stmt = $pdo->prepare(
            "UPDATE Conta SET saldo = saldo - ? WHERE id_conta = ?"
        );
        $stmt->execute([$valorTotal, $conta["id_conta"]]);
        $stmt = $pdo->prepare("
            INSERT INTO Carteira (id_usuario, id_criptomoeda, quantidade)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE quantidade = quantidade + VALUES(quantidade)
        ");
        $stmt->execute([$idUsuario, $idCripto, $quantidade]);
        $stmt = $pdo->prepare("
            INSERT INTO Transacao
            (id_conta, id_criptomoeda, tipo, quantidade, valor_total, data_hora)
            VALUES (?, ?, 'COMPRA', ?, ?, NOW())
        ");
        $stmt->execute([
            $conta["id_conta"],
            $idCripto,
            $quantidade,
            $valorTotal
        ]);
        $pdo->commit();
        resposta("Compra realizada com sucesso.");
    } catch (Exception $e) {
        $pdo->rollBack();
        resposta($e->getMessage(), [], 400);
    }
}
if ($acao === "vender") {
    if (!isset($_SESSION["id_usuario"])) {
        resposta("Faça login primeiro.", [], 401);
    }
    $idUsuario = $_SESSION["id_usuario"];
    $idCripto = filter_input(INPUT_POST, "id_criptomoeda", FILTER_VALIDATE_INT);
    $quantidade = filter_input(INPUT_POST, "quantidade", FILTER_VALIDATE_FLOAT);
    if (!$idCripto || !$quantidade || $quantidade <= 0) {
        resposta("Informe uma quantidade válida.", [], 400);
    }
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "SELECT id_conta FROM Conta WHERE id_usuario = ? FOR UPDATE"
        );
        $stmt->execute([$idUsuario]);
        $conta = $stmt->fetch();
        if (!$conta) {
            throw new Exception("Conta não encontrada.");
        }
        $stmt = $pdo->prepare("
            SELECT quantidade
            FROM Carteira
            WHERE id_usuario = ? AND id_criptomoeda = ?
            FOR UPDATE
        ");
        $stmt->execute([$idUsuario, $idCripto]);
        $carteira = $stmt->fetch();

        if (!$carteira || $carteira["quantidade"] < $quantidade) {
            throw new Exception("Quantidade insuficiente na carteira.");
        }
        $stmt = $pdo->prepare("
            SELECT valor
            FROM HistoricoPreco
            WHERE id_criptomoeda = ?
            ORDER BY data_hora DESC, id_historico DESC
            LIMIT 1
        ");
        $stmt->execute([$idCripto]);
        $preco = $stmt->fetch();
        if (!$preco) {
            throw new Exception("Preço não encontrado.");
        }
        $valorTotal = $quantidade * (float)$preco["valor"];
        $stmt = $pdo->prepare("
            UPDATE Carteira
            SET quantidade = quantidade - ?
            WHERE id_usuario = ? AND id_criptomoeda = ?
        ");
        $stmt->execute([$quantidade, $idUsuario, $idCripto]);
        $stmt = $pdo->prepare(
            "UPDATE Conta SET saldo = saldo + ? WHERE id_conta = ?"
        );
        $stmt->execute([$valorTotal, $conta["id_conta"]]);
        $stmt = $pdo->prepare("
            INSERT INTO Transacao
            (id_conta, id_criptomoeda, tipo, quantidade, valor_total, data_hora)
            VALUES (?, ?, 'VENDA', ?, ?, NOW())
        ");
        $stmt->execute([
            $conta["id_conta"],
            $idCripto,
            $quantidade,
            $valorTotal
        ]);
        $pdo->commit();
        resposta("Venda realizada com sucesso.");
    } catch (Exception $e) {
        $pdo->rollBack();
        resposta($e->getMessage(), [], 400);
    }
}
resposta("Ação não encontrada.", [], 404);
?>
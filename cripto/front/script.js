const criptomoedas = [
    {
        nome: "Bitcoin",
        simbolo: "BTC",
        preco: 350000,
        variacao: "+2,5%"
    },
    {
        nome: "Ethereum",
        simbolo: "ETH",
        preco: 18000,
        variacao: "+1,8%"
    },
    {
        nome: "Solana",
        simbolo: "SOL",
        preco: 850,
        variacao: "-0,7%"
    }
];
let saldo = 10000;
let carteira = [];
let transacoes = [];
function formatar(valor) {
    return valor.toLocaleString("pt-BR", {
        style: "currency",
        currency: "BRL"
    });
}
function carregarMercado() {
    const tabela = document.getElementById("tabelaCriptos");
    const select = document.getElementById("cripto");
    tabela.innerHTML = "";
    select.innerHTML = "";
    criptomoedas.forEach((cripto, index) => {
        tabela.innerHTML += `
            <tr>
                <td>${cripto.nome} (${cripto.simbolo})</td>
                <td>${formatar(cripto.preco)}</td>
                <td>${cripto.variacao}</td>
            </tr>
        `;
        select.innerHTML += `
            <option value="${index}">${cripto.nome}</option>
        `;
    });
}
function atualizarCarteira() {
    const tabela = document.getElementById("tabelaCarteira");
    tabela.innerHTML = "";
    let valorTotal = 0;
    carteira.forEach(item => {
        const cripto = criptomoedas[item.indice];
        const valor = item.quantidade * cripto.preco;
        valorTotal += valor;
        tabela.innerHTML += `
            <tr>
                <td>${cripto.nome}</td>
                <td>${item.quantidade}</td>
                <td>${formatar(valor)}</td>
            </tr>
        `;
    });
    document.getElementById("valorCarteira").textContent =
        formatar(valorTotal);
    document.getElementById("totalCriptos").textContent =
        carteira.length;
}
function atualizarSaldo() {
    document.getElementById("saldo").textContent = formatar(saldo);
}
function atualizarHistorico() {
    const tabela = document.getElementById("tabelaTransacoes");

    tabela.innerHTML = "";
    transacoes.forEach(transacao => {
        tabela.innerHTML += `
            <tr>
                <td>${transacao.operacao}</td>
                <td>${transacao.cripto}</td>
                <td>${transacao.quantidade}</td>
                <td>${formatar(transacao.valor)}</td>
            </tr>
        `;
    });
}
document.getElementById("tradeForm").addEventListener("submit", function(event) {
    event.preventDefault();
    const operacao = document.getElementById("operacao").value;
    const indice = Number(document.getElementById("cripto").value);
    const quantidade = Number(document.getElementById("quantidade").value);
    const cripto = criptomoedas[indice];
    const valorTotal = quantidade * cripto.preco;
    const mensagem = document.getElementById("mensagem");
    if (quantidade <= 0 || !Number.isFinite(quantidade)) {
        mensagem.textContent = "Informe uma quantidade válida.";
        return;
    }
    let item = carteira.find(item => item.indice === indice);
    if (operacao === "compra") {
        if (valorTotal > saldo) {
            mensagem.textContent = "Saldo insuficiente.";
            return;
        }
        saldo -= valorTotal;
        if (item) {
            item.quantidade += quantidade;
        } else {
            carteira.push({
                indice: indice,
                quantidade: quantidade
            });
        }
        mensagem.textContent = "Compra realizada com sucesso!";
    } else {
        if (!item || item.quantidade < quantidade) {
            mensagem.textContent = "Quantidade insuficiente na carteira.";
            return;
        }
        item.quantidade -= quantidade;
        saldo += valorTotal;
        if (item.quantidade === 0) {
            carteira = carteira.filter(
                carteiraItem => carteiraItem.indice !== indice
            );
        }
        mensagem.textContent = "Venda realizada com sucesso!";
    }
    transacoes.push({
        operacao: operacao === "compra" ? "Compra" : "Venda",
        cripto: cripto.nome,
        quantidade: quantidade,
        valor: valorTotal
    });
    atualizarSaldo();
    atualizarCarteira();
    atualizarHistorico();
    document.getElementById("quantidade").value = "";
});
document.getElementById("formCadastro").addEventListener("submit", function(event) {
    event.preventDefault();
    const nome = document.getElementById("nome").value;
    const email = document.getElementById("email").value;
    const cpf = document.getElementById("cpf").value;
    const telefone = document.getElementById("telefone").value;
    const senha = document.getElementById("senha").value;
    if (!nome || !email || !cpf || !telefone || !senha) {
        document.getElementById("mensagemCadastro").textContent =
            "Preencha todos os campos.";

        return;
    }
    document.getElementById("mensagemCadastro").textContent =
        "Cadastro realizado com sucesso! (Demonstração)";

    this.reset();
});
carregarMercado();
atualizarSaldo();
atualizarCarteira();
atualizarHistorico();
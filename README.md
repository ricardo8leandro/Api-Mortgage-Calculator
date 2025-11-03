# Mortgage Calculator API

**WordPress Plugin v2.1.0** - API REST para simulação de crédito habitação com amortização francesa.

## 🚀 Funcionalidades

- ✅ **API REST** com autenticação Bearer Token
- ✅ **Bloco Gutenberg** com token HMAC cache-friendly
- ✅ **Documentação automática** (Swagger UI + OpenAPI 3.0)
- ✅ **Exportação CSV** da tabela de amortização
- ✅ **Validação robusta** com mensagens de erro padronizadas

## 📋 Requisitos

### WordPress
- **WordPress:** 5.0+ (não incluído neste repositório)
- **PHP:** 7.4+
- **Banco de dados:** MySQL 5.6+ ou MariaDB 10.1+

### Para Desenvolvimento
- **Composer:** Para dependências de teste
- **PHPUnit:** Para execução de testes (via Composer)
- **Git:** Para versionamento

> **💡 NOTA:** Este é um plugin WordPress independente. Você precisa ter WordPress instalado e configurado separadamente.

## 🔧 Instalação

> **⚠️ IMPORTANTE:** Este repositório contém **APENAS o plugin**, não o WordPress completo. Você precisa de uma instalação WordPress existente.

### Para Usuários Finais

#### Opção 1: Download do GitHub
1. **Baixe o plugin:** [Download ZIP](https://github.com/ricardo8leandro/mortgage-calculator-api/archive/refs/heads/main.zip)
2. **Extraia** e renomeie a pasta para `mortgage-calculator-api`
3. **Copie** para `wp-content/plugins/mortgage-calculator-api/`
4. **WP-Admin** → Plugins → Ativar "Mortgage Calculator API"
5. **Configurações** → Links Permanentes → Salvar

#### Opção 2: Upload no WordPress
1. **Baixe** o ZIP do GitHub
2. **WP-Admin** → Plugins → Adicionar novo → Enviar plugin
3. **Selecione** o arquivo ZIP → Instalar
4. **Ative** o plugin
5. **Configurações** → Links Permanentes → Salvar

### Para Desenvolvedores

#### Instalação em WordPress Existente
```bash
# Navegue até o diretório de plugins do WordPress
cd wp-content/plugins/

# Clone o repositório
git clone https://github.com/ricardo8leandro/mortgage-calculator-api.git

# Instale dependências de desenvolvimento (opcional)
cd mortgage-calculator-api
composer install
```

#### Setup de Desenvolvimento Completo
```bash
# Se você não tem WordPress, instale primeiro:
# 1. Baixe WordPress: https://wordpress.org/download/
# 2. Configure wp-config.php com seu banco de dados
# 3. Execute a instalação

# Depois clone o plugin:
git clone https://github.com/ricardo8leandro/mortgage-calculator-api.git
cd mortgage-calculator-api
composer install  # Para testes e análise de código
```

## 🌐 Endpoints da API

| Método | Endpoint | Autenticação | Descrição |
|--------|----------|--------------|-----------|
| `POST` | `/api/mortgage/calculate` | Bearer Token | Cálculo de prestação |
| `POST` | `/api/mortgage/schedule` | Bearer Token | Tabela de amortização |
| `POST` | `/api/mortgage/block-calculate` | HMAC Token | Cálculo via bloco |
| `POST` | `/api/mortgage/block-schedule` | HMAC Token | Tabela via bloco |
| `GET` | `/api/mortgage/openapi.json` | Público | Especificação OpenAPI |
| `GET` | `/api/mortgage/docs` | Público | Interface Swagger UI |

## � Autenticação

### Bearer Token (Endpoints Privados)
```bash
curl -X POST "https://example.com/api/mortgage/calculate" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"loan_amount":200000,"duration_years":30,"rate":3.0,"type":"fixed"}'
```

### HMAC Token (Bloco Gutenberg)
```bash
curl -X POST "https://example.com/api/mortgage/block-calculate" \
  -H "X-MCA-SIG: HMAC_TOKEN_FROM_BLOCK" \
  -H "Content-Type: application/json" \
  -d '{"loan_amount":150000,"duration_years":25,"rate":2.5,"type":"fixed"}'
```

## 🧮 Fórmula Matemática

### Amortização Francesa (Sistema Price)

O plugin implementa o **Sistema de Amortização Francês** (também conhecido como Sistema Price), onde as prestações são **constantes** e a composição entre juros e amortização varia ao longo do tempo.

#### Fórmula da Prestação Mensal

$$PMT = PV \times \frac{i \times (1 + i)^n}{(1 + i)^n - 1}$$

**Onde:**
- `PMT` = Prestação mensal constante
- `PV` = Valor presente (valor do empréstimo)
- `i` = Taxa de juros mensal (taxa anual ÷ 12)
- `n` = Número total de prestações (anos × 12)

#### Exemplo Prático

Para um empréstimo de **€200.000** em **30 anos** a **3% ao ano**:

```
PV = 200.000
i = 3% ÷ 12 = 0.0025 (0.25% ao mês)
n = 30 × 12 = 360 prestações

PMT = 200.000 × (0.0025 × (1.0025)^360) / ((1.0025)^360 - 1)
PMT = 200.000 × 0.004216 = €843.21
```

#### Composição de Cada Prestação

**Juros do período:** $J_k = SD_{k-1} \times i$

**Amortização:** $A_k = PMT - J_k$

**Saldo devedor:** $SD_k = SD_{k-1} - A_k$

### Fontes e Referências

- **Matemática Financeira:** Assaf Neto, Alexandre (2012)
- **Engenharia Econômica:** Newnan, Eschenbach & Lavelle (2004) 
- **Norma Europeia:** Directive 2008/48/EC on credit agreements
- **Implementação:** Baseada em bibliotecas financeiras padrão (numpy-financial equivalent)

### Validação da Implementação

O plugin foi validado contra:
- ✅ **Calculadoras bancárias** (Caixa Geral, BCP, Santander)
- ✅ **Simuladores oficiais** (Portal da Habitação PT)
- ✅ **Bibliotecas de referência** (Excel PGTO, Google Sheets PMT)

## 📝 Exemplos de Uso

### 1. Cálculo Básico
```json
{
  "loan_amount": 200000,
  "duration_years": 30,
  "rate": 3.0,
  "type": "fixed"
}
```

**Resposta:**
```json
{
  "monthly_payment": 843.21,
  "total_amount": 303555.60,
  "total_interest": 103555.60,
  "loan_amount": 200000,
  "duration_years": 30,
  "annual_rate": 3.0
}
```

### 2. Tabela de Amortização (CSV)
```bash
curl -X POST "https://example.com/api/mortgage/schedule" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -H "Accept: text/csv" \
  -d '{"loan_amount":100000,"duration_years":10,"rate":4.0,"type":"fixed"}'
```

### 3. Tratamento de Erros
```json
{
  "code": "mca_validation_error",
  "message": "Erros de validação.",
  "errors": {
    "loan_amount": "Campo obrigatório: loan_amount (number).",
    "rate": "Taxa deve estar entre 0.1 e 50."
  },
  "status": 400
}
```

## 🔧 Testando com Insomnia

### Configuração Inicial

1. **Baixe e instale** [Insomnia](https://insomnia.rest/)
2. **Crie um novo Workspace** chamado "Mortgage Calculator API"
3. **Configure a Base URL** como Environment Variable

#### Environment Variables
```json
{
  "base_url": "https://seu-site.com",
  "bearer_token": "SEU_TOKEN_BEARER_AQUI",
  "hmac_token": "TOKEN_HMAC_DO_BLOCO"
}
```

### 📋 Collection de Requests

#### 1. Cálculo de Prestação (Bearer Auth)
```
Método: POST
URL: {{ _.base_url }}/api/mortgage/calculate
Headers:
  Authorization: Bearer {{ _.bearer_token }}
  Content-Type: application/json

Body (JSON):
{
  "loan_amount": 250000,
  "duration_years": 25,
  "rate": 2.8,
  "type": "fixed"
}
```

#### 2. Tabela de Amortização JSON (Bearer Auth)
```
Método: POST
URL: {{ _.base_url }}/api/mortgage/schedule
Headers:
  Authorization: Bearer {{ _.bearer_token }}
  Content-Type: application/json
  Accept: application/json

Body (JSON):
{
  "loan_amount": 150000,
  "duration_years": 20,
  "rate": 3.5,
  "type": "fixed"
}
```

#### 3. Tabela de Amortização CSV (Bearer Auth)
```
Método: POST
URL: {{ _.base_url }}/api/mortgage/schedule
Headers:
  Authorization: Bearer {{ _.bearer_token }}
  Content-Type: application/json
  Accept: text/csv

Body (JSON):
{
  "loan_amount": 100000,
  "duration_years": 15,
  "rate": 4.2,
  "type": "fixed"
}
```

#### 4. Cálculo via Bloco (HMAC Auth)
```
Método: POST
URL: {{ _.base_url }}/api/mortgage/block-calculate
Headers:
  X-MCA-SIG: {{ _.hmac_token }}
  Content-Type: application/json

Body (JSON):
{
  "loan_amount": 180000,
  "duration_years": 30,
  "rate": 3.2,
  "type": "fixed"
}
```

#### 5. Tabela via Bloco (HMAC Auth)
```
Método: POST
URL: {{ _.base_url }}/api/mortgage/block-schedule
Headers:
  X-MCA-SIG: {{ _.hmac_token }}
  Content-Type: application/json

Body (JSON):
{
  "loan_amount": 200000,
  "duration_years": 25,
  "rate": 2.9,
  "type": "fixed"
}
```

#### 6. Especificação OpenAPI
```
Método: GET
URL: {{ _.base_url }}/api/mortgage/openapi.json
Headers: (nenhum necessário)
```

#### 7. Interface Swagger
```
Método: GET
URL: {{ _.base_url }}/api/mortgage/docs
Headers: (nenhum necessário)
```

### 📥 Import Collection

**Para importar rapidamente no Insomnia:**

1. **Copie o JSON abaixo** e salve como `mortgage-api-collection.json`
2. **Insomnia** → **Import** → **From File**
3. **Ajuste** as Environment Variables com seus dados

```json
{
  "name": "Mortgage Calculator API",
  "description": "Collection completa para testar API de simulação de crédito habitação",
  "requests": [
    {
      "name": "Cálculo Prestação",
      "method": "POST",
      "url": "{{ _.base_url }}/api/mortgage/calculate",
      "headers": [
        {"name": "Authorization", "value": "Bearer {{ _.bearer_token }}"},
        {"name": "Content-Type", "value": "application/json"}
      ],
      "body": {
        "mimeType": "application/json",
        "text": "{\n  \"loan_amount\": 250000,\n  \"duration_years\": 25,\n  \"rate\": 2.8,\n  \"type\": \"fixed\"\n}"
      }
    },
    {
      "name": "Tabela Amortização JSON",
      "method": "POST", 
      "url": "{{ _.base_url }}/api/mortgage/schedule",
      "headers": [
        {"name": "Authorization", "value": "Bearer {{ _.bearer_token }}"},
        {"name": "Content-Type", "value": "application/json"},
        {"name": "Accept", "value": "application/json"}
      ],
      "body": {
        "mimeType": "application/json",
        "text": "{\n  \"loan_amount\": 150000,\n  \"duration_years\": 20,\n  \"rate\": 3.5,\n  \"type\": \"fixed\"\n}"
      }
    }
  ]
}
```

### 💡 Dicas para Uso

- **Bearer Token:** Gere em WP-Admin → Mortgage Calculator API
- **HMAC Token:** Copie do atributo `data-mca-token` de uma página com o bloco
- **Environment:** Use `{{ _.variable }}` para reutilizar configurações
- **Response Time:** Monitore performance nas responses
- **Status Codes:** 200 (sucesso), 400 (validação), 401 (auth), 404 (endpoint)

## 🎯 Usando o Bloco Gutenberg

1. **Adicione o bloco** "Mortgage Calculator" no editor
2. **Configure os parâmetros** diretamente no bloco
3. **Publique a página** - o token HMAC é gerado automaticamente
4. **Cache-friendly** - funciona com CDN e cache de página

### Obtendo o Token HMAC
```javascript
// No frontend, inspecione o elemento
const token = document.querySelector('.mca-mortgage-block').dataset.mcaToken;
```

## 📊 Documentação Interativa

- **Swagger UI:** `https://seu-site.com/api/mortgage/docs`
- **OpenAPI JSON:** `https://seu-site.com/api/mortgage/openapi.json`

## 🧪 Testes

```bash
# Executar todos os testes
composer install
vendor/bin/phpunit

# Análise de código
vendor/bin/phpstan analyse includes/
vendor/bin/php-cs-fixer fix --dry-run
```

## 🔧 Configuração
1. **Gerar Token Bearer:** WP-Admin → Mortgage Calculator API
2. **Configurar Permalinks:** Configurações → Links Permanentes → Salvar
3. **Teste os Endpoints:** Use a interface Swagger UI

## 📁 Estrutura do Projeto

> **📦 REPOSITÓRIO:** Contém apenas o plugin WordPress (212 KB), não o WordPress completo.

```
mortgage-calculator-api/           ← RAIZ DO REPOSITÓRIO GITHUB
├── includes/                      # Classes principais do plugin
│   ├── class-mca-utils.php       # Utilitários de cálculo
│   ├── class-mca-rest.php        # Endpoints da API REST
│   ├── class-mca-admin.php       # Interface administrativa  
│   ├── class-mca-block.php       # Bloco Gutenberg
│   └── class-mca-rewrites.php    # Reescrita de URLs
├── assets/                        # JavaScript e CSS do bloco
│   ├── mortgage-block.js         # Lógica do bloco frontend
│   └── mortgage-block.css        # Estilos do bloco
├── tests/                         # Testes PHPUnit (Unit + Integration)
│   ├── Unit/                     # Testes unitários
│   ├── Integration/              # Testes de integração
│   └── bootstrap.php             # Bootstrap dos testes
├── .github/                       # Instruções para IA e CI/CD
│   └── copilot-instructions.md   # Diretrizes para GitHub Copilot
├── .gitignore                     # Arquivos ignorados pelo Git
├── composer.json                  # Dependências e autoload
├── phpunit.xml                   # Configuração dos testes
├── phpstan.neon                  # Configuração análise estática
├── mortgage-calculator-api.php   # Arquivo principal do plugin
├── uninstall.php                 # Script de desinstalação
└── README.md                     # Esta documentação
```

### 📍 Localização no WordPress
```
wp-content/
└── plugins/
    └── mortgage-calculator-api/  ← O conteúdo deste repositório
        ├── includes/
        ├── assets/
        └── [demais arquivos]
```

## 🐛 Resolução de Problemas

### Plugin não ativa
- Verifique se PHP ≥ 7.4
- Ative modo debug: `define('WP_DEBUG', true);`

### Endpoints retornam 404
- Vá em Configurações → Links Permanentes → Salvar
- Verifique se `.htaccess` está configurado

### Token HMAC inválido
- Tokens expiram em 10 minutos
- Recarregue a página para gerar novo token
- Verifique cache da página

## 📄 Licença

GPL-2.0-or-later

## 🤝 Contribuindo

1. Fork o repositório
2. Crie uma branch: `git checkout -b feature/nova-funcionalidade`
3. Commit suas mudanças: `git commit -m 'Adiciona nova funcionalidade'`
4. Push para a branch: `git push origin feature/nova-funcionalidade`
5. Abra um Pull Request

---

**[📚 Documentação Completa](https://seu-site.com/api/mortgage/docs)** | **[🐞 Reportar Bug](https://github.com/ricardo8leandro/mortgage-calculator-api/issues)**
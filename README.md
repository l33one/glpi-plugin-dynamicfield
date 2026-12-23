# Campos Dinâmicos Formulário (dynamicfields)

Plugin GLPI que adiciona o tipo de questão **"Campo Dinâmico"** aos **formulários nativos do GLPI 11**: um campo **somente-leitura** preenchido automaticamente a partir de um **atributo de uma questão anterior** do mesmo formulário.

> **Exemplo de uso:** um formulário pede "Computador" (questão *Objeto do GLPI*). O *Campo Dinâmico* exibe automaticamente a **localização** ou o **número de série** do item escolhido, sem o usuário digitar nada.

| | |
|---|---|
| **GLPI** | 11.0.x (formulários nativos) |
| **PHP** | 8.0+ |
| **Licença** | GPL-2.0-or-later |

> **Breaking change na 3.0.0:** o suporte a GLPI 10 / Formcreator (e o patch que ele exigia) foi removido. Quem ainda usa GLPI 10 deve permanecer na **2.0.0**. Ao atualizar para a 3.0.0, as tabelas legadas de parâmetros do Formcreator (`glpi_plugin_dynamicfields_*parameters`) são removidas na instalação; a configuração dos campos dinâmicos nativos do GLPI 11 (gravada no `extra_data` das questões) e a política de atributos não são afetadas.

---

## Índice

1. [Funcionalidades](#funcionalidades)
2. [Limitações](#limitações)
3. [Instalação](#instalação)
4. [Manual do usuário (editor de formulários)](#manual-do-usuário-editor-de-formulários)
5. [Documentação técnica](#documentação-técnica)
6. [FAQ / Solução de problemas](#faq--solução-de-problemas)
7. [Desenvolvimento e contribuição](#desenvolvimento-e-contribuição)
8. [Licença](#licença)

---

## Funcionalidades

* Novo tipo de questão **"Campo Dinâmico"** no editor de formulários nativo do GLPI 11, registrado via `QuestionTypesManager::registerPluginQuestionType` (API oficial, sem patch em outro plugin).
* **Origem apenas compatível**: questões anteriores do tipo **Objeto do GLPI** ou **Dropdown de objeto** do mesmo formulário.
* **Atributos a exibir**: um ou mais atributos do item selecionado na origem (ex.: `name`, `serial`, `otherserial`, `locations_id`, ...), combináveis com **separador**, **fallback** e **template** (`{atributo}`).
* **Colunas sensíveis bloqueadas**: senhas, tokens, PIN e demais credenciais/PII nunca aparecem na lista de atributos.
* **Colunas de sistema bloqueadas**: `id`, `entities_id`, `is_deleted`, `is_template`, etc., também são ocultadas.
* **Política de atributos** por itemtype/perfil (allow/deny) configurável na página do plugin, aplicada no editor, nos endpoints AJAX e na validação da resposta.
* **Valor em tempo real**: ao selecionar o objeto na origem, o campo dinâmico é preenchido via AJAX, sem recarregar a página.
* **Valor recalculado no servidor**: no submit, o valor é resolvido novamente a partir do item de origem — o valor enviado pelo navegador não é confiável nem usado.
* **Atributos calculados**: valores que não são colunas puras do item são resolvidos pelo motor de busca do GLPI.
* **Compatível com "obrigatório"**: o campo dinâmico pode ser marcado como obrigatório no editor.
* **i18n**: português do Brasil e inglês.

---

## Limitações

* O campo dinâmico **não funciona em formulários públicos** (anônimos): o preenchimento via AJAX exige sessão autenticada.
* A origem deve ser uma questão **anterior** ao campo dinâmico na ordem do formulário.
* Apenas questões **Objeto do GLPI** e **Dropdown de objeto** podem ser origens.

---

## Instalação

### Requisitos

* GLPI **11.0.x** instalado e funcional.
* PHP **8.0+**.
* Nenhum outro plugin é necessário.

### Instalação e ativação

1. Extraia o plugin em `plugins/dynamicfields` (o diretório **precisa** se chamar `dynamicfields`), ou instale pelo Marketplace do GLPI.
2. Em **Administração → Plugins**, instale e ative **Campos Dinâmicos Formulário**.
3. O tipo de questão "Campo Dinâmico" passa a aparecer no editor de formulários nativo (Administração → Formulários).

### Resolução de problemas na instalação

| Sintoma | Causa provável | Solução |
|---|---|---|
| O diretório do plugin deve chamar `dynamicfields` | Nome da pasta incorreto | Instale em `plugins/dynamicfields` |
| O tipo "Campo Dinâmico" não aparece no editor | Plugin inativo ou GLPI < 11 | Confirme o plugin ativo e a versão do GLPI (11.0.x) |
| "GLPI 11 form API not found" | GLPI sem a API de formulários nativos | Atualize para o GLPI 11.0.x |

---

## Manual do usuário (editor de formulários)

### Criando um campo dinâmico

1. Em **Administração → Formulários**, abra (ou crie) um formulário e vá ao editor.
2. Adicione a questão que será a **origem** — tipo **Objeto do GLPI** ou **Dropdown** — configurada normalmente (ex.: um objeto `Computer`, com a pergunta "Qual computador?").
3. Adicione outra questão e escolha o tipo **Campo Dinâmico**.
4. Configure **Questão de origem** e **Atributos a exibir** (ver abaixo).
5. **Salve** o formulário.

### O que é "Questão de origem"

É a questão anterior do formulário que vai "fornecer" o objeto. A lista mostra apenas questões compatíveis (Objeto do GLPI ou Dropdown) **posicionadas antes** do campo dinâmico.

### O que é "Atributos a exibir"

Após escolher a origem, escolha **quais atributos** do item selecionado serão exibidos. As opções são montadas dinamicamente a partir das colunas do itemtype da origem (ex.: para `Computer`: `name`, `serial`, `otherserial`, `locations_id`, ...). Colunas sensíveis e de sistema são removidas automaticamente.

### Múltiplos atributos, separador, fallback e template

É possível selecionar mais de um atributo no mesmo campo dinâmico:

* **Atributos**: ex. `name` e `comment`;
* **Separador**: texto inserido entre os valores (padrão ` - `);
* **Fallback**: valor exibido quando o item/origem não puder ser resolvido ou todos os atributos estiverem vazios;
* **Template** (opcional): substitui o separador, usando placeholders `{atributo}` (ex.: `{name} ({comment})`).

### Política de atributos por itemtype/perfil

Em **Configuração do plugin → Política de atributos** é possível cadastrar regras por itemtype e perfil:

* **Allow**: restringe os atributos permitidos (lista vazia = sem restrição adicional);
* **Deny**: bloqueia atributos específicos (tem precedência sobre allow);
* **Perfil**: `All profiles` aplica a regra globalmente; regras de perfil são combinadas com as globais.

A política é aplicada no editor (lista de atributos), nos endpoints AJAX e na validação/salvamento das respostas. A denylist fixa de colunas sensíveis/PII continua ativa mesmo sem regras configuradas.

### Comportamento no formulário em execução

Quando o usuário preenche a **questão de origem** (seleciona o computador):

1. O campo dinâmico é **preenchido automaticamente** com o valor do atributo escolhido.
2. O campo fica **somente-leitura** (não é possível editar).
3. Ao trocar o objeto na origem, o valor é recalculado.
4. No **submit**, o valor é recalculado no servidor a partir da resposta da origem e gravado na resposta do formulário.

> O campo dinâmico pode ser marcado como **obrigatório** — a validação é feita no momento da submissão.

---

## Documentação técnica

### Arquitetura e fluxo de dados

```
┌────────────────────────── EDITOR ────────────────────────────┐
│ 1. Designer escolhe "Questão de origem"                      │
│ 2. JS (js/dynamicfields_glpi11.js) dispara                   │
│    front/ajax.php?action=get_source_questions_glpi11         │
│    front/ajax.php?action=get_attributes_glpi11               │
│    -> popula os selects de origem e de atributos             │
│ 3. Ao salvar, a configuração vai para o extra_data (JSON)    │
│    da questão nativa do GLPI 11                              │
└──────────────────────────────────────────────────────────────┘

┌────────────────────────── RUNTIME ───────────────────────────┐
│ 1. O campo renderiza <input readonly> com                    │
│    data-source-question / data-attributes                    │
│ 2. Ao mudar a questão de origem, o JS dispara                │
│    front/ajax.php?action=get_field_value_glpi11              │
│    -> helper::resolveConfiguredValue() resolve o valor       │
│ 3. No submit, prepareEndUserAnswer() recalcula o valor no    │
│    servidor a partir da resposta da questão de origem        │
└──────────────────────────────────────────────────────────────┘
```

Componentes principais:

* `PluginDynamicfieldsQuestiontype11` (`inc/glpi11/questiontype11.class.php`): o tipo de questão nativo — renderização (editor + usuário final), validação da configuração e recálculo do valor no submit.
* `PluginDynamicfieldsQuestionExtraDataConfig` (`inc/glpi11/questionextradataconfig.class.php`): a configuração persistida no `extra_data` da questão.
* `PluginDynamicfieldsHelper` (`inc/helper.class.php`): utilitários — atributos exibíveis de um itemtype, política de atributos, compatibilidade/acesso da questão de origem e resolução de valores.
* `front/ajax.php`: endpoints AJAX do editor e do runtime.
* `front/config.form.php`: página de configuração (política de atributos + manual visual).

O plugin **não cria tabelas próprias**: a configuração vive no `extra_data` das questões nativas e a política de atributos na Config do GLPI (`plugin:Dynamicfields`).

### Estrutura de arquivos

```
dynamicfields/
├── setup.php                        # declaração, requisitos e registro do tipo de questão
├── hook.php                         # install/uninstall (limpeza das tabelas legadas <= 2.0.0)
├── dynamicfields.xml                # metadados para o catálogo/marketplace do GLPI
├── README.md                        # este documento
├── locales/
│   ├── pt_BR.po / pt_BR.mo          # português do Brasil
│   └── en_GB.po / en_GB.mo          # inglês (padrão)
├── inc/
│   ├── helper.class.php             # PluginDynamicfieldsHelper
│   └── glpi11/
│       ├── questiontype11.class.php
│       └── questionextradataconfig.class.php
├── templates/
│   ├── config/                      # manual visual + política de atributos
│   └── questiontype/                # editor + usuário final
├── front/
│   ├── ajax.php                     # endpoints AJAX (GLPI 11)
│   └── config.form.php              # página de configuração
├── js/dynamicfields_glpi11.js       # comportamento editor + runtime
├── css/dynamicfields.css            # estilos do campo
└── public/                          # assets servidos pelo GLPI 11 (espelho de js/css)
```

### Endpoints AJAX

**`front/ajax.php`** — exige sessão autenticada e token CSRF válido.

| `action` | Uso | Parâmetros | Resposta |
|---|---|---|---|
| `get_source_questions_glpi11` | Editor | `form_id`, `question_id` (opcional) | JSON com as questões de origem compatíveis |
| `get_attributes_glpi11` | Editor | `source_question_id`, `question_id` (opcional) | JSON com os atributos exibíveis |
| `get_field_value_glpi11` | Usuário final | `source_question_id`, `question_id`, `items_id`, `attributes`, `separator`, `fallback`, `template` | JSON `{"value": "...", "display": "..."}` |

### Atributos exibidos

Em `PluginDynamicfieldsHelper::getBaseAttributesForItemtype($itemtype)`:

1. Usa os **search options** do itemtype (`getSearchOptions()`), filtrando apenas colunas da **tabela principal** do item.
2. Remove `datatype` sensíveis: `password`, `passwd`, `file`, `files`, `image`.
3. Remove colunas em `SENSITIVE_COLUMNS`: `passwd`, `password`, `api_token`, `cookie_token`, `session_token`, `glpiauthsecret`, `pin`, além de PII/campos internos.
4. Remove colunas em `SYSTEM_COLUMNS`: `id`, `entities_id`, `is_recursive`, `is_deleted`, `is_template`, `template`.
5. Fallback: se não houver search options, usa as colunas brutas da tabela principal (com o mesmo filtro de sensíveis/sistema).
6. `getAttributesForItemtype()` aplica ainda a allowlist legada (`attribute_allowlist`) e a política configurada em `attribute_policy` (allow/deny por itemtype e perfil).

A resolução de valor (`resolveAttributeValue`) lê a coluna direto do item; se o atributo não for coluna pura (ex.: e-mail de um usuário que vive em outra tabela), resolve via `Search` do GLPI.

---

## FAQ / Solução de problemas

**O campo dinâmico aparece vazio no formulário.** Confira que a origem foi selecionada e os atributos configurados no editor; o preenchimento acontece ao **alterar** a questão de origem e na carga da página.

**O select de atributos fica vazio.** Nenhuma coluna exibível encontrada para o itemtype da origem (ou a origem não é suportada). Colunas sensíveis/de sistema são ocultadas por design.

**Uso GLPI 10.** A partir da 3.0.0 o plugin é somente GLPI 11. Permaneça na **2.0.0** (última versão com suporte a GLPI 10/Formcreator).

---

## Desenvolvimento e contribuição

* **Testes**: a suíte em `tests/` roda contra um GLPI 11 real (`php tests/run-tests.php`, com `GLPI_ROOT` apontando para a instalação de teste).
* **Bugs e melhorias**: abra uma issue descrevendo o ambiente (versão do GLPI), o passo a passo e o resultado esperado vs obtido.

---

## Licença

GPL-2.0-or-later — veja os cabeçalhos dos arquivos e o arquivo `LICENSE`.

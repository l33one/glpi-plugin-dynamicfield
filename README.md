# Campos Dinâmicos Formulário (dynamicfields)

Plugin GLPI que adiciona o tipo de questão **"Campo Dinâmico"** (`dynamic`): um campo **somente-leitura** preenchido automaticamente a partir de um **atributo de uma questão anterior** do mesmo formulário.

> **Exemplo de uso:** um formulário pede "Computador" (questão *Objeto do GLPI* / item). O *Campo Dinâmico* exibe automaticamente a **localização** ou o **número de série** do item escolhido.

| Modo | GLPI | Dependência |
|---|---|---|
| Formcreator (legado) | 10.x | Formcreator **2.13.x** + patch `formcreator_get_question_types` |
| Nativo | 11.x | Formulários nativos do GLPI (sem Formcreator) |

| | |
|---|---|
| **PHP** | 8.0+ |
| **Licença** | GPL-2.0-or-later |

---

## Índice

1. [Funcionalidades](#funcionalidades)
2. [Limitações](#limitações)
3. [Instalação](#instalação)
   1. [Requisitos por modo](#requisitos-por-modo)
   2. [GLPI 11: formulários nativos (sem patch)](#glpi-11-formulários-nativos-sem-patch)
   3. [GLPI 10 + Formcreator: modo legado (com patch)](#glpi-10--formcreator-modo-legado-com-patch)
   4. [Resolução de problemas na instalação](#resolução-de-problemas-na-instalação)
4. [Manual do usuário (designer)](#manual-do-usuário-designer)
   1. [Criando um campo dinâmico no GLPI 11](#criando-um-campo-dinâmico-no-glpi-11)
   2. [Criando um campo dinâmico no GLPI 10 / Formcreator](#criando-um-campo-dinâmico-no-glpi-10--formcreator)
   3. [O que é "Questão de origem"](#o-que-é-questão-de-origem)
   4. [O que é "Atributo a exibir"](#o-que-é-atributo-a-exibir)
   5. [Múltiplos atributos, separador, fallback e template](#múltiplos-atributos-separador-fallback-e-template)
   6. [Política de atributos por itemtype/perfil](#política-de-atributos-por-itemtypeperfil)
   7. [Comportamento no formulário em execução](#comportamento-no-formulário-em-execução)
5. [Documentação técnica](#documentação-técnica)
   1. [Arquitetura e fluxo de dados](#arquitetura-e-fluxo-de-dados)
   2. [Estrutura de arquivos](#estrutura-de-arquivos)
   3. [Tabelas do banco de dados](#tabelas-do-banco-de-dados)
   4. [Endpoints AJAX](#endpoints-ajax)
   5. [Registro do tipo de questão (patch)](#registro-do-tipo-de-questão-patch)
   6. [Atributos exibidos](#atributos-exibidos)
6. [FAQ / Solução de problemas](#faq--solução-de-problemas)
7. [Desenvolvimento e contribuição](#desenvolvimento-e-contribuição)
8. [Licença](#licença)

---

## Funcionalidades

Comuns aos dois modos (GLPI 11 nativo e GLPI 10/Formcreator):

* Novo tipo de questão **"Campo Dinâmico"** no designer de formulários.
* **Origem apenas compatível**: uma questão anterior que seleciona um objeto do GLPI (ver abaixo).
* **Atributo a exibir**: colunas da tabela principal do itemtype da origem (ex.: `name`, `serial`, `otherserial`, `locations_id`, ...), com suporte a múltiplos atributos, separador, fallback e template.
* **Colunas sensíveis bloqueadas**: senhas, tokens, PIN e demais credenciais nunca aparecem na lista de atributos.
* **Colunas de sistema bloqueadas**: `id`, `entities_id`, `is_deleted`, `is_template`, etc., também são ocultadas.
* **Política de atributos por itemtype/perfil** (allow/deny) aplicada no designer, nos endpoints AJAX e na validação/salvamento.
* **Valor em tempo real**: ao selecionar o objeto na origem, o campo dinâmico é preenchido via AJAX, sem recarregar a página, e fica somente-leitura.
* **Recálculo no servidor**: no submit o valor é recalculado a partir da resposta da questão de origem, em vez de confiar no valor enviado pelo navegador.
* **Compatível com "obrigatório"**: o campo dinâmico pode ser marcado como obrigatório no designer.
* **i18n**: português do Brasil e inglês.

Específico de cada modo:

| | GLPI 11 (nativo) | GLPI 10 + Formcreator (legado) |
|---|---|---|
| Onde aparece | Designer de formulários nativos, categoria **Resposta curta** → **Campo Dinâmico** | Designer do Formcreator, tipo **Campo Dinâmico** (`dynamic`) |
| Questões de origem | **Item** e **Item dropdown** dos formulários nativos | **Objeto do GLPI** (`glpiselect`) e **Dropdown** (`dropdown`) |
| Dependência extra | Nenhuma (sem Formcreator, **sem patch**) | Formcreator **2.13.x** + patch `formcreator_get_question_types` |
| Persistência | Resposta nativa do formulário do GLPI 11 (valor recalculado no servidor) | `formcreator_field_{id}` na resposta do Formcreator (aparece no ticket via `##FULLFORM##`) |

---

## Limitações

* O campo dinâmico **não funciona em formulários públicos** (anônimos): o preenchimento via AJAX exige sessão autenticada, nos dois modos. Se você precisa deste caso, colabore via issue/pull request.
* A origem deve ser uma questão **anterior** ao campo dinâmico na ordem do formulário (mesma seção: rank menor; seção anterior: seção de ordem menor).
* Apenas questões que selecionam um objeto do GLPI podem ser origem (GLPI 11: Item/Item dropdown; GLPI 10: Objeto do GLPI/Dropdown) — não é possível, hoje, usar "Texto", "Select", etc. como origem.
* **Só no GLPI 10**: exige o **patch no Formcreator** (ver [Instalação](#instalação)) — sem ele o tipo de questão não aparece. No GLPI 11 não há patch nem dependência do Formcreator.
* A compatibilidade declarada é GLPI **10.x e 11.x** (`setup.php`: `min 10.0.0` / `max 12.0`, com `max` exclusivo; `dynamicfields.xml`: `~10.0.0` e `~11.0.0`). GLPI 12 ainda não é suportado.

---

## Instalação

Nos dois modos, o diretório do plugin deve se chamar exatamente **`dynamicfields`** (ex.: `plugins/dynamicfields`), seja instalando pelo tarball da release (`dynamicfields-<versão>.tar.gz`), pelo marketplace/catálogo de plugins ou manualmente a partir do repositório.

### Requisitos por modo

| Modo | GLPI | Dependência | PHP |
|---|---|---|---|
| Nativo | 11.x | Formulários nativos do GLPI (sem Formcreator, sem patch) | 8.0+ |
| Legado | 10.x | Formcreator **2.13.x** instalado e ativo + patch (abaixo) | 8.0+ |

### GLPI 11: formulários nativos (sem patch)

1. Instale o plugin em `plugins/dynamicfields` (ou pelo catálogo/marketplace).
2. Em **Administração → Plugins**, instale e ative **Campos Dinâmicos Formulário**. Não é preciso instalar o Formcreator nem aplicar patch algum.
3. Em **Administração → Formulários**, abra (ou crie) um formulário: o tipo **Campo Dinâmico** fica disponível na categoria **Resposta curta** do designer.

Se a pré-verificação acusar que a API de formulários do GLPI 11 não foi encontrada, confirme que a versão do GLPI é 11.x e que o plugin está ativo; desativar e reativar o plugin força o registro do tipo de questão.

### GLPI 10 + Formcreator: modo legado (com patch)

1. Instale e ative primeiro o **Formcreator 2.13.x**.
2. Instale este plugin em `plugins/dynamicfields`.
3. Aplique o patch no Formcreator (obrigatório neste modo):

O Formcreator descobre tipos de questão por `glob` de arquivos em `inc/field/` e por um **namespace fixo** (`GlpiPlugin\Formcreator\Field\<Tipo>Field`) — **não existe** hook oficial para registrar um tipo de outro plugin.

Este plugin adiciona esse hook (`formcreator_get_question_types`) no Formcreator por meio de um script **idempotente** e **reversível**:

```bash
cd glpi
php plugins/dynamicfields/patches/apply.php
```

O script detecta automaticamente o Formcreator em `plugins/formcreator`. Opções:

```bash
php plugins/dynamicfields/patches/apply.php --status                     # verifica o estado (PATCHED / NOT_PATCHED)
php plugins/dynamicfields/patches/apply.php --formcreator=/caminho/formcreator
php plugins/dynamicfields/patches/apply.php --revert                     # remove o patch (reversível)
```

> Após **atualizar o Formcreator**, reexecute o `apply.php` para reaplicar o patch (a atualização sobrescreve o arquivo `inc/fields.class.php`).

4. Em **Administração → Plugins**, ative **Campos Dinâmicos Formulário** (com o Formcreator já ativo).

> No GLPI 10, o formulário só oferece o tipo "Campo Dinâmico" se o patch tiver sido aplicado **e** o Formcreator estiver ativo.

### Resolução de problemas na instalação

| Sintoma | Modo | Causa provável | Solução |
|---|---|---|---|
| O tipo "Campo Dinâmico" não aparece no designer | GLPI 11 | Plugin inativo ou GLPI fora de 11.x | Ative o plugin em Administração → Plugins; confirme a versão do GLPI; procure em Resposta curta |
| "GLPI 11 form API not found" na pré-verificação | GLPI 11 | GLPI não é 11.x ou instalação incompleta | Confirme a versão 11.x e a integridade da instalação |
| O plugin requisita "Formcreator is not patched..." | GLPI 10 | Patch não aplicado | `php plugins/dynamicfields/patches/apply.php` |
| O tipo "Campo Dinâmico" não aparece no designer | GLPI 10 | Patch não aplicado ou Formcreator inativo | Reaplique o patch; confirme o Formcreator ativo |
| O diretório do plugin deve chamar `dynamicfields` | Ambos | Nome da pasta incorreto | Instale em `plugins/dynamicfields` |
| Erro após upgrade do Formcreator | GLPI 10 | O patch foi sobrescrito | Reexecute `apply.php` |
| Erro na pré-verificação de config | Ambos | Tipo não registrado | GLPI 10: aplique o patch; ambos: desative e reative o plugin |

---

## Manual do usuário (designer)

### Criando um campo dinâmico no GLPI 11

1. Em **Administração → Formulários**, abra (ou crie) um formulário e entre no designer.
2. Adicione primeiro a questão que será a **origem**: uma questão do tipo **Item** ou **Item dropdown**, configurada normalmente (ex.: itemtype `Computer`, com a pergunta "Qual computador?").
3. Adicione outra questão **depois** da origem e escolha, na categoria **Resposta curta**, o tipo **Campo Dinâmico**.
4. Configure os parâmetros do campo dinâmico: **Questão de origem**, **Atributos a exibir** e, opcionalmente, separador, fallback e template (ver abaixo).
5. **Salve** o formulário e teste o preenchimento: ao selecionar o item na origem, o campo dinâmico é preenchido automaticamente e fica somente-leitura.

Não há patch nem Formcreator neste modo: se o tipo não aparecer, veja a tabela de [resolução de problemas](#resolução-de-problemas-na-instalação).

### Criando um campo dinâmico no GLPI 10 / Formcreator

1. No **Form Creator → Forms**, abra (ou crie) um formulário e vá ao **designer** de um item.
2. Adicione o **item** que será a "origem" — uma questão do tipo **Objeto do GLPI** ou **Dropdown** — configurada normalmente (ex.: um objeto `Computer`, com a pergunta "Qual computador?").
3. Adicione outro **item** depois da origem e escolha o tipo de questão **Campo Dinâmico**.
4. Configure os parâmetros do campo dinâmico (ver abaixo).
5. **Salve** o formulário.

### O que é "Questão de origem"

É a questão anterior do formulário que vai "fornecer" o objeto. A lista mostra apenas questões compatíveis (GLPI 11: Item/Item dropdown; GLPI 10: Objeto do GLPI/Dropdown) **posicionadas antes** do campo dinâmico, com o formato:

```
[Computer] Qual computador?
```

Quando só existe uma origem compatível, ela já é pré-selecionada automaticamente.

### O que é "Atributo a exibir"

Após escolher a origem, escolha **qual coluna** do item selecionado será exibida. As opções são montadas dinamicamente das colunas do itemtype da origem (ex.: para `Computer`: `name`, `serial`, `otherserial`, `locations_id`, ...). Colunas sensíveis e de sistema são removidas automaticamente.

### Múltiplos atributos, separador, fallback e template

É possível selecionar mais de um atributo no mesmo campo dinâmico (nos dois modos):

* **Atributos**: ex. `name` e `comment`;
* **Separador**: texto inserido entre os valores (padrão ` - `);
* **Fallback**: valor exibido quando o item/origem não puder ser resolvido ou todos os atributos estiverem vazios;
* **Template** (opcional): substitui o separador, usando placeholders `{atributo}` (ex.: `{name} ({comment})`).

A configuração antiga com um único `attribute` continua válida e é convertida automaticamente.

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
3. O valor permanece caso o usuário troque o objeto na origem (é recalculado).
4. No **submit**, o valor é recalculado no servidor a partir da resposta da origem e salvo na resposta do formulário — no GLPI 11, na resposta nativa; no GLPI 10/Formcreator, em `formcreator_field_{id}`, aparecendo em `##FULLFORM##` no ticket gerado.

> O campo dinâmico pode ser marcado como **obrigatório** — a validação é feita no momento da submissão.

---

## Documentação técnica

### Arquitetura e fluxo de dados

```
┌────────────────────────── DESIGNER ──────────────────────────┐
│ 1. Designer escolhe "Questão de origem" no parâmetro         │
│ 2. JS (js/dynamicfields.js) dispara                          │
│    front/ajax.php?action=get_attributes                      │
│    -> popula o <select> "Atributo a exibir" com as colunas   │
│       do itemtype da origem (helper::getAttributesForItemtype)│
│ 3. Ao salvar, Formcreator persiste os 2 parâmetros nas       │
│    tabelas deste plugin (via prepareQuestionInputForSave)    │
└──────────────────────────────────────────────────────────────┘

┌────────────────────────── FRONTEND ──────────────────────────┐
│ 1. O campo renderiza <input type="text" readonly> nomeado    │
│    formcreator_field_{id}, com data-source-question/attribute│
│ 2. Ao mudar a questão de origem, o JS dispara                │
│    front/ajax.php?action=get_field_value                     │
│    -> helper::resolveAttributeValue() resolve o valor        │
│    -> valor injetado no input                                │
│ 3. No submit, o valor viaja em formcreator_field_{id}        │
│    e é gravado na resposta do Formcreator (##FULLFORM##)     │
└──────────────────────────────────────────────────────────────┘
```

Componentes principais:

* `PluginDynamicfieldsField` (`inc/field.class.php`): o tipo de questão. Registra os dois parâmetros, renderiza o campo (designer + runtime), faz parsing/validação do valor e valida o designer (`prepareQuestionInputForSave`).
* `PluginDynamicfieldsHelper` (`inc/helper.class.php`): utilitários — lista origens compatíveis, lista atributos exibíveis de um itemtype, resolve o valor de um atributo para um item (coluna direta ou via motor de busca).
* `PluginDynamicfieldsSourceQuestionParameter` e `PluginDynamicfieldsAttributeParameter`: os dois parâmetros de designer, seguindo a convenção do Formcreator (`plugin_formcreator_questions_id` + `fieldname` + `values` + `uuid`).
* `front/ajax.php`: os dois endpoints `get_attributes` (designer) e `get_field_value` (usuário final).
* `patches/apply.php`: injeta o hook `formcreator_get_question_types` no Formcreator.

### Estrutura de arquivos

```
dynamicfields/
├── setup.php                        # declaração, requisitos e hooks do plugin
├── hook.php                         # install/uninstall (tabelas) + registro do tipo "dynamic"
├── dynamicfields.xml                # metadados para o marketplace do GLPI
├── README.md                        # este documento
├── locales/
│   ├── pt_BR.po / pt_BR.mo          # português do Brasil
│   └── en_GB.po / en_GB.mo          # inglês (padrão)
├── inc/
│   ├── field.class.php              # PluginDynamicfieldsField (tipo de questão)
│   ├── helper.class.php             # PluginDynamicfieldsHelper (fontes, atributos, resolução)
│   ├── sourcequestionparameter.class.php
│   └── attributeparameter.class.php
├── templates/
│   ├── field/dynamicfield.html.twig
│   └── questionparameter/
│       ├── dynamic_source_question.html.twig
│       └── dynamic_attribute.html.twig
├── front/
│   └── ajax.php                     # get_attributes + get_field_value
├── js/dynamicfields.js              # comportamento designer + frontend
├── css/dynamicfields.css            # estilos do campo
└── patches/
    ├── apply.php                    # aplica/reverte/verifica o patch no Formcreator
    └── formcreator-2.13-fields.class.php.patch   # diff de referência
```

### Tabelas do banco de dados

Criadas no `install` (e removidas no `uninstall`) do plugin:

| Tabela | Conteúdo |
|---|---|
| `glpi_plugin_dynamicfields_sourcequestionparameters` | Parâmetro "Questão de origem" (coluna `values` = id da questão de origem) |
| `glpi_plugin_dynamicfields_attributeparameters` | Parâmetro "Atributo a exibir" (coluna `values` = nome do atributo) |

Ambas seguem a convenção de parâmetros do Formcreator:

```
id                              int UNSIGNED PK AUTO_INCREMENT
plugin_formcreator_questions_id int UNSIGNED  (FK lógica para a questão)
fieldname                       varchar(255)  ('source_question' | 'attribute')
values                          longtext      (valor do parâmetro)
uuid                            varchar(80)   (usado em export/import)
```

Há índices em `plugin_formcreator_questions_id` e na combinação `(plugin_formcreator_questions_id, fieldname)`.

### Endpoints AJAX

**`front/ajax.php`** — exige sessão autenticada; proteção CSRF via `Html::checkAjaxInput()` (GLPI 11) ou verificação manual de token (GLPI 10).

| `action` | Uso | Parâmetros | Resposta |
|---|---|---|---|
| `get_attributes` | Designer | `source_question_id`, `question_id` (opcional), `fieldtype` (opcional) | HTML do `<select>` de atributos (renderizado via Twig) |
| `get_field_value` | Usuário final | `source_question_id`, `items_id`, `attribute` | JSON `{"value": "...", "display": "..."}` |

### Registro do tipo de questão (patch)

O Formcreator não expõe hook oficial para registrar tipos de questão de outros plugins. O script `patches/apply.php` adiciona, em `plugins/formcreator/inc/fields.class.php`:

1. Um método público `getExternalTypes()` que agrega os tipos declarados pelo hook `formcreator_get_question_types`.
2. Chamadas a esse método dentro de `getTypes()`, `getClasses()` e `getFieldClassname()`.
3. Marcadores `// BEGIN dynamicfields` / `// END dynamicfields` para aplicação/reversão confiável.

O hook é usado pelo `hook.php` deste plugin:

```php
// hook.php
function plugin_dynamicfields_get_question_types() {
   return [
      'dynamic' => [
         'classname' => 'PluginDynamicfieldsField',
         'file'      => PLUGIN_DYNAMICFIELDS_ROOT . '/inc/field.class.php',
      ],
   ];
}
```

O `setup.php` valida o estado do patch nos pré-requisitos (`PluginFormcreatorFields::getExternalTypes`).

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

**O campo dinâmico aparece vazio no formulário.** Confira que a origem foi selecionada e o atributo configurado no designer; o preenchimento acontece ao **alterar** a questão de origem. Se o valor era pré-preenchido (default answer), o JS tenta resolver na carga da página.

**O valor não aparece no ticket.** O valor é salvo em `formcreator_field_{id}` na resposta do formulário. Verifique se o ticket usa `##FULLFORM##`.

**O select "Atributo a exibir" fica vazio.** Nenhuma coluna exibível encontrada para o itemtype da origem (ou a origem não é suportada). Colunas sensíveis/de sistema são ocultadas por design.

**No GLPI 11, o tipo "Campo Dinâmico" não aparece.** Confirme o plugin ativo em **Administração → Plugins** e procure o tipo na categoria **Resposta curta** do designer em **Administração → Formulários**. Neste modo não há patch nem Formcreator envolvidos.

**Depois de atualizar o Formcreator, o tipo de questão sumiu.** O upgrade sobrescreve `inc/fields.class.php`. Reexecute `php plugins/dynamicfields/patches/apply.php`.

---

## Desenvolvimento e contribuição

* **Modelo dos arquivos**: siga a convenção de classes do Formcreator (extender `PluginFormcreatorAbstractField` / `PluginFormcreatorAbstractQuestionParameter`).
* **CI (GitHub Actions)**: o workflow está pronto em `docs/ci.yml` e passa a rodar ao ser movido para `.github/workflows/ci.yml` (a integração usada para abrir o PR não tem permissão `workflows` para criar arquivos em `.github/workflows/`); ele roda `php -l` em todos os arquivos PHP (PHP 8.1 e 8.2), o teste sem GLPI `tests/i18n-ux-test.php` e a verificação de locales (recompila os `.mo` a partir dos `.po` e falha se houver diferença). A suíte completa `php tests/run-tests.php` é de integração: os demais testes chamam `df_test_boot()` e exigem um GLPI 10/11 instalado com banco (e, nos testes `http-*`, um GLPI acessível via HTTP), por isso ela não roda no CI sem GLPI — rode-a no container/ambiente de teste.
* **Testes manuais sugeridos**: no GLPI 11, criar formulário nativo com origem (Item) + campo dinâmico (Resposta curta), submeter e conferir a resposta/ticket; no GLPI 10 + Formcreator 2.13 (com patch), o mesmo fluxo no designer do Formcreator.
* **Bugs e melhorias**: abra uma issue descrevendo o ambiente (versões do GLPI/Formcreator), o passo a passo e o resultado esperado vs obtido.

---

## Licença

GPL-2.0-or-later — veja os cabeçalhos dos arquivos e o arquivo `LICENSE`.
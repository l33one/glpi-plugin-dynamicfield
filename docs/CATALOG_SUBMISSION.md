# Submissão ao catálogo oficial de plugins GLPI — checklist

Documento de preparação para submeter o **dynamicfields** (Campos Dinâmicos
Formulário) ao catálogo oficial em <https://plugins.glpi-project.org>.
Nada aqui submete o plugin automaticamente: os passos marcados com
**[Leewan]** são manuais, na conta dele.

Estado já preparado no repositório:

- `dynamicfields.xml` na raiz, com nome, chave `dynamicfields`, descrições
  (en/pt_BR), homepage, download, issues, readme, changelog, autor, licenças,
  tags, idiomas e versões com `download_url` para os tarballs das releases.
  - Versão **2.0.0**: compatibilidade `~10.0.0` e `~11.0.0`
    (asset `dynamicfields-2.0.0.tar.gz` existe na release).
  - Versão **1.0.1**: compatibilidade `~10.0.0`
    (asset `dynamicfields-1.0.1.tar.gz` existe na release).
  - A entrada da versão **1.0.0 foi removida**: a release 1.0.0 não tem o
    asset `dynamicfields-1.0.0.tar.gz`, então o `download_url` dela estava
    quebrado. Não reintroduzir sem antes publicar o asset com esse nome exato.
- Compatibilidade consistente entre `setup.php` e `dynamicfields.xml`:
  `setup.php` declara `min 10.0.0` / `max 12.0`, onde `max` é um limite
  **exclusivo** nos requisitos de plugin do GLPI — ou seja, GLPI 10.x e 11.x.
  Isso equivale às compatibilidades `~10.0.0` + `~11.0.0` do XML.
- `homepage` em `plugin_version_dynamicfields()` preenchida com a URL do
  repositório.
- README cobrindo os dois modos: GLPI 11 nativo (sem patch) e
  GLPI 10/Formcreator legado (com patch).
- CI pronta em `docs/ci.yml` (**pendente de ativação**: mover para
  `.github/workflows/ci.yml` — a integração do GitHub usada no PR retornou
  `403 Resource not accessible by integration` ao tentar criar o arquivo em
  `.github/workflows/`, por falta da permissão `workflows`):
  `mkdir -p .github/workflows && git mv docs/ci.yml .github/workflows/ci.yml`.
  O workflow roda `php -l` em todos os PHP (8.1/8.2), teste
  sem GLPI (`tests/i18n-ux-test.php`) e verificação de locales (`.mo`
  recompilado dos `.po`; falha se desatualizado). A suíte completa
  `php tests/run-tests.php` exige GLPI instalado + banco (e HTTP nos testes
  `http-*`), então roda no ambiente de teste, não no CI.

## Checklist antes de submeter

- [ ] **[Leewan] Screenshots reais** substituindo as ilustrações geradas
      atuais (arquivos JPEG com extensão `.png` em
      `public/templates/config/images/`, referenciados em `<logo>` e
      `<screenshots>` do XML). Recomendado, no mínimo:
  - [ ] Designer de formulários do **GLPI 11** mostrando a questão
        **Campo Dinâmico** (categoria Resposta curta) e sua configuração
        (questão de origem + atributos);
  - [ ] Formulário **em execução** no GLPI 11, com a origem selecionada e o
        campo dinâmico preenchido (somente-leitura);
  - [ ] (Opcional) Designer/runtime do modo GLPI 10 + Formcreator.
  - Salvar como PNG de verdade (não JPEG renomeado), manter os nomes/caminhos
    referenciados no XML ou atualizar `<logo>`/`<screenshots>` para os novos
    caminhos, e conferir que as URLs raw abrem publicamente.
- [ ] **[Leewan] Recompilar os locales** antes da release:
      `python3 locales/compile_mo.py locales/*.po` e commitar os
      `locales/*.mo` resultantes (o CI falha se o `.mo` estiver desatualizado
      em relação aos `.po`).
- [ ] **[Leewan] Conferir a descrição do repositório no GitHub** (texto
      sugerido abaixo) e, se quiser, os tópicos (ex.: `glpi`, `glpi-plugin`,
      `formcreator`, `forms`).
- [ ] Validar o XML uma última vez: abrir a URL raw (abaixo) e conferir
      versões, compatibilidades e `download_url`s acessíveis sem login.

## Submissão (manual)

- [ ] **[Leewan]** Criar conta / entrar em
      <https://plugins.glpi-project.org> (conta do catálogo de plugins).
- [ ] **[Leewan]** Submeter o plugin informando a URL pública do XML raw:
      `https://raw.githubusercontent.com/l33one/glpi-plugin-dynamicfield/master/dynamicfields.xml`
- [ ] **[Leewan]** Aguardar a revisão da equipe do catálogo e responder a
      eventuais pedidos de ajuste (screenshots, descrição, compatibilidade).
      A aprovação/publicação no catálogo não é automática nem imediata.
- [ ] Depois de aprovado, conferir a página do plugin no catálogo
      (logo, screenshots, versões e links de download) e testar a instalação
      pelo marketplace em um GLPI 11 e, se possível, em um GLPI 10.

## A cada nova versão (release)

1. Atualizar a versão em `setup.php` (`PLUGIN_DYNAMICFIELDS_VERSION`) e o
   changelog/notas da release.
2. Recompilar os locales: `python3 locales/compile_mo.py locales/*.po`
   (commitar os `.mo`).
3. Rodar a suíte completa no ambiente com GLPI: `php tests/run-tests.php`.
4. Gerar o tarball com o nome exato **`dynamicfields-<versão>.tar.gz`**,
   contendo a pasta `dynamicfields/` na raiz do arquivo (o diretório do
   plugin precisa se chamar `dynamicfields` ao extrair em `plugins/`).
5. Publicar a release no GitHub com esse tarball como asset.
6. Adicionar a nova `<version>` em `dynamicfields.xml` (número,
   compatibilidades `~10.0.0`/`~11.0.0` conforme o caso e `download_url`
   apontando para o asset) — só depois de o asset existir, para não repetir
   o problema da 1.0.0.
7. Conferir que o catálogo detectou a nova versão (ele relê o XML
   periodicamente; se demorar, verificar a URL raw e os links).

## Descrição sugerida do repositório no GitHub

Texto pronto para colar em *Settings → General → Description* (ou no campo
"About" da página do repositório), cobrindo os dois modos:

> GLPI plugin: "Dynamic Field" question type — a read-only field auto-filled
> in real time from an attribute of a previous item/dropdown question.
> Native forms on GLPI 11 (no patch) and Formcreator on GLPI 10.

Alternativa em português:

> Plugin GLPI: tipo de questão "Campo Dinâmico" — campo somente-leitura
> preenchido em tempo real a partir de um atributo de uma questão anterior
> (item/dropdown). Formulários nativos no GLPI 11 (sem patch) e Formcreator
> no GLPI 10.

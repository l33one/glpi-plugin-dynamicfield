<?php
/*
 * -------------------------------------------------------------------------
 *  GLPI Plugin "Campos Dinâmicos Formulário" (dynamicfields)
 *  -------------------------------------------------------------------------
 *  Configuration page of the plugin. As the plugin has no tunable option,
 *  the page shows a visual guide: what the "Campo Dinâmico" question type
 *  does and how GLPI administrators build it in GLPI 11 native forms
 *  (Administration > Forms) or, on GLPI 10, in the Formcreator designer
 *  (legacy).
 *
 *  Reached from the Plugins list via the "Configure" button
 *  ($PLUGIN_HOOKS['config_page']).
 *  -------------------------------------------------------------------------
 *  LICENSE: GPL-2.0+
 *  -------------------------------------------------------------------------
 */

include('../../../inc/includes.php');
require_once dirname(__DIR__) . '/inc/helper.class.php';

// Any user allowed to view the plugin configuration can open the page; only
// users with config UPDATE can change the attribute policy.
Session::checkRight('config', READ);

global $CFG_GLPI, $DB;
$redirectUrl = ($CFG_GLPI['root_doc'] ?? '') . '/plugins/dynamicfields/front/config.form.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['df_policy_action'])) {
   Session::checkRight('config', UPDATE);
   Session::checkCSRF($_POST);

   $action = (string)$_POST['df_policy_action'];
   $itemtypeInput = trim((string)($_POST['itemtype'] ?? ''));
   $profileId = max(0, (int)($_POST['profile_id'] ?? 0));
   $policy = PluginDynamicfieldsHelper::getAttributePolicyRules();

   $parseAttributeList = static function ($raw): array {
      $out = [];
      if (!is_string($raw)) {
         return $out;
      }
      foreach (preg_split('/[\s,;]+/', strtolower($raw)) ?: [] as $value) {
         $value = trim($value);
         if ($value !== '') {
            $out[] = $value;
         }
      }
      return array_values(array_unique($out));
   };

   $saveItemtype = static function (string $input) {
      if ($input === '' || !class_exists($input) || !is_subclass_of($input, CommonDBTM::class)) {
         return '';
      }
      $reflection = new ReflectionClass($input);
      if ($reflection->isAbstract()) {
         return '';
      }
      return $reflection->getName();
   };

   if ($action === 'delete') {
      $itemtype = $saveItemtype($itemtypeInput);
      if ($itemtype !== '') {
         $policy = array_values(array_filter($policy, static function ($rule) use ($itemtype, $profileId) {
            return !(
               strcasecmp((string)$rule['itemtype'], $itemtype) === 0
               && (int)$rule['profile_id'] === $profileId
            );
         }));
         PluginDynamicfieldsHelper::saveAttributePolicy($policy);
         Session::addMessageAfterRedirect(__('Attribute policy rule removed.', 'dynamicfields'));
      }
      header('Location: ' . $redirectUrl);
      exit;
   }

   if ($action === 'save') {
      $itemtype = $saveItemtype($itemtypeInput);
      $error = '';
      if ($itemtype === '') {
         $error = __('Invalid itemtype.', 'dynamicfields');
      } else {
         if ($profileId > 0) {
            $profileExists = false;
            foreach ($DB->request([
               'SELECT' => ['id'],
               'FROM' => 'glpi_profiles',
               'WHERE' => ['id' => $profileId],
               'LIMIT' => 1,
            ]) as $profileRow) {
               $profileExists = true;
               break;
            }
            if (!$profileExists) {
               $error = __('Invalid profile.', 'dynamicfields');
            }
         }
      }

      $allow = $parseAttributeList($_POST['allow'] ?? '');
      $deny = $parseAttributeList($_POST['deny'] ?? '');
      if ($error === '') {
         $baseAttributes = PluginDynamicfieldsHelper::getBaseAttributesForItemtype($itemtype);
         foreach (array_unique(array_merge($allow, $deny)) as $attribute) {
            if (!array_key_exists($attribute, $baseAttributes)) {
               $error = sprintf(
                  __('Invalid attribute "%1$s" for itemtype %2$s.', 'dynamicfields'),
                  $attribute,
                  $itemtype
               );
               break;
            }
         }
      }

      if ($error !== '') {
         Session::addMessageAfterRedirect($error, false, ERROR);
         header('Location: ' . $redirectUrl);
         exit;
      }

      $policy = array_values(array_filter($policy, static function ($rule) use ($itemtype, $profileId) {
         return !(
            strcasecmp((string)$rule['itemtype'], $itemtype) === 0
            && (int)$rule['profile_id'] === $profileId
         );
      }));
      if (!empty($allow) || !empty($deny)) {
         $policy[] = [
            'itemtype' => $itemtype,
            'profile_id' => $profileId,
            'allow' => $allow,
            'deny' => $deny,
         ];
      }
      PluginDynamicfieldsHelper::saveAttributePolicy($policy);
      Session::addMessageAfterRedirect(__('Attribute policy saved.', 'dynamicfields'));
      header('Location: ' . $redirectUrl);
      exit;
   }
}

Html::header(
   __('Dynamic field usage manual', 'dynamicfields'),
   $_SERVER['PHP_SELF'],
   'config',
   'plugin',
   'dynamicfields'
);

// Page style (modern, soft palette).
// GLPI 11 serves static plugin resources from the plugin `public/` directory and
// maps the URL `/plugins/<key>/<resource>` to `public/<resource>`. GLPI 10 serves
// them directly, so the `/public` prefix must be part of the URL there.
global $CFG_GLPI;
$assetsUrl = ($CFG_GLPI['root_doc'] ?? '') . '/plugins/dynamicfields'
   . (version_compare(GLPI_VERSION, '11.0', '>=') ? '' : '/public');
echo Html::css($assetsUrl . '/css/config_manual.css');

$manual = [
   'title'       => __('Dynamic field usage manual', 'dynamicfields'),
   'plugin_name'    => __('Campos Dinâmicos Formulário', 'dynamicfields'),
   'plugin_version' => PLUGIN_DYNAMICFIELDS_VERSION,
   'eyebrow'        => __('GLPI 11 native · GLPI 10 + Formcreator', 'dynamicfields'),
   'images_dir'     => $assetsUrl . '/templates/config/images',
   'description'    => __(
      'Adds the "Dynamic field" question type to GLPI 11 native forms and, on GLPI 10, '
      . 'to Formcreator forms (legacy): a read-only field that is filled automatically '
      . 'from an attribute of a previous question (item/GLPI object or dropdown) of the '
      . 'same form.',
      'dynamicfields'
   ),
   'example'        => __(
      'Example: a ticket form asks for "Computer" (GLPI object question); next to it, the '
      . 'Dynamic field displays the location or serial number of the chosen computer -- '
      . 'without the user typing anything.',
      'dynamicfields'
   ),
   'runtime' => [
      'image'   => 'runtime.png',
      'icon'    => 'fas fa-eye',
      'caption' => __(
         'In the final form, the value is filled in automatically and the field is read-only.',
         'dynamicfields'
      ),
   ],
   'sections' => [
      'designer_glpi11' => [
         'icon'    => 'fas fa-project-diagram',
         'tone'    => 'indigo',
         'title'   => __('Creating a dynamic field on GLPI 11 (native forms)', 'dynamicfields'),
         'steps'   => [
            __('In Administration > Forms, open (or create) a form and edit its questions.', 'dynamicfields'),
            __('Add the source question first: an item or dropdown question located before the dynamic field (e.g. a Computer item, with the question "Which computer?").', 'dynamicfields'),
            __('Add another question, choose the "Short answer" category and then the "Dynamic field" question type.', 'dynamicfields'),
            __('Set its parameters: "Source question" (the previous item/dropdown question) and the attributes to display (see below).', 'dynamicfields'),
            __('Save the form. No Formcreator and no patch are required on GLPI 11.', 'dynamicfields'),
         ],
      ],
      'designer' => [
         'icon'    => 'fas fa-project-diagram',
         'tone'    => 'indigo',
         'title'   => __('Creating a dynamic field on GLPI 10 + Formcreator (legacy)', 'dynamicfields'),
         'steps'   => [
            __('In Form Creator > Forms, open (or create) a form and go to the designer of an item.', 'dynamicfields'),
            __('Add the item that will be the "source": a question of type "GLPI object" or "Dropdown", configured normally (e.g. a Computer object, with the question "Which computer?").', 'dynamicfields'),
            __('Add another item and choose the question type "Dynamic field".', 'dynamicfields'),
            __('Set its parameters: "Source question" and "Attribute to display" (see below).', 'dynamicfields'),
            __('Save the form.', 'dynamicfields'),
         ],
         'image'   => 'designer.png',
         'caption' => __(
            'Adding a question with the "Dynamic field" type in the Formcreator designer.',
            'dynamicfields'
         ),
      ],
      'source_question' => [
         'icon'    => 'fas fa-mouse-pointer',
         'tone'    => 'cyan',
         'title'   => __('What is "Source question"', 'dynamicfields'),
         'text'    => __(
            'It is the previous question of the form that "provides" the object. The list shows '
            . 'only compatible questions (item/GLPI object or Dropdown) located before the '
            . 'dynamic field, in the format:',
            'dynamicfields'
         ),
         'example' => '[Computer] Which computer?',
         'note'    => __(
            'When there is only one compatible source, it is already preselected automatically.',
            'dynamicfields'
         ),
         'image'   => 'source.png',
         'caption' => __(
            'The "Source question" parameter lists the previous compatible questions.',
            'dynamicfields'
         ),
      ],
      'attribute' => [
         'icon'    => 'fas fa-list-ul',
         'tone'    => 'violet',
         'title'   => __('What is "Attribute to display"', 'dynamicfields'),
         'text'    => __(
            'After choosing the source, choose which column of the selected item will be '
            . 'displayed. The options are built dynamically from the columns of the source '
            . 'itemtype (e.g. for Computer: name, serial, otherserial, locations_id, ...). '
            . 'Sensitive and system columns are removed automatically.',
            'dynamicfields'
         ),
         'image'   => 'attribute.png',
         'caption' => __(
            'The "Attribute to display" parameter lists the columns of the source item type.',
            'dynamicfields'
         ),
      ],
      'limitations' => [
         'icon'    => 'fas fa-exclamation-triangle',
         'tone'    => 'amber',
         'title'   => __('Limitations', 'dynamicfields'),
         'steps'   => [
            __('The dynamic field does not work in public (anonymous) forms: filling it requires an authenticated session.', 'dynamicfields'),
            __('The source must be a question located before the dynamic field in the form order.', 'dynamicfields'),
            __('Only item ("GLPI object") and "Dropdown" questions can be used as source.', 'dynamicfields'),
            __('On GLPI 10, the Formcreator patch is required (see the README for installation); on GLPI 11 native forms, no patch is required.', 'dynamicfields'),
         ],
         'image'   => 'order.png',
         'caption' => __(
            'The source question must be above the dynamic field; a source below it is ignored.',
            'dynamicfields'
         ),
      ],
   ],
];

$profiles = [0 => __('All profiles', 'dynamicfields')];
foreach ($DB->request([
   'SELECT' => ['id', 'name'],
   'FROM' => 'glpi_profiles',
   'ORDER' => 'name',
]) as $profileRow) {
   $profiles[(int)$profileRow['id']] = (string)$profileRow['name'];
}

$policyRows = [];
foreach (PluginDynamicfieldsHelper::getAttributePolicyRules() as $rule) {
   $policyRows[] = [
      'itemtype' => (string)$rule['itemtype'],
      'profile_id' => (int)$rule['profile_id'],
      'profile_name' => $profiles[(int)$rule['profile_id']] ?? ('#' . (int)$rule['profile_id']),
      'allow' => implode(', ', $rule['allow']),
      'deny' => implode(', ', $rule['deny']),
   ];
}
usort($policyRows, static function ($a, $b) {
   return strcasecmp($a['itemtype'], $b['itemtype']) ?: ($a['profile_id'] <=> $b['profile_id']);
});

$itemtypes = [];
foreach (get_declared_classes() as $declaredClass) {
   if (!is_subclass_of($declaredClass, CommonDBTM::class)) {
      continue;
   }
   try {
      $reflection = new ReflectionClass($declaredClass);
      if (!$reflection->isAbstract()) {
         $itemtypes[] = $reflection->getName();
      }
   } catch (\Throwable $e) {
   }
}
$itemtypes = array_values(array_unique(array_merge([
   'Computer', 'Monitor', 'NetworkEquipment', 'Peripheral', 'Phone', 'Printer',
   'Software', 'User', 'Group', 'Location', 'Supplier', 'Entity', 'ITILCategory',
], $itemtypes)));
sort($itemtypes);

Glpi\Application\View\TemplateRenderer::getInstance()->display(
   '@dynamicfields/config/policy.html.twig',
   [
      'policy_rules' => $policyRows,
      'profiles' => $profiles,
      'itemtypes' => $itemtypes,
      'csrf_token' => PluginDynamicfieldsHelper::getCsrfToken(),
   ]
);

Glpi\Application\View\TemplateRenderer::getInstance()->display(
   '@dynamicfields/config/manual.html.twig',
   $manual
);

Html::footer();
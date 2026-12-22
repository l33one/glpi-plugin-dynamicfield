<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

define('PLUGIN_DYNAMICFIELDS_VERSION', '2.0.0');
define('PLUGIN_DYNAMICFIELDS_ROOT', __DIR__);

function plugin_init_dynamicfields() {
   global $PLUGIN_HOOKS;

   $PLUGIN_HOOKS['csrf_compliant']['dynamicfields'] = true;
   $PLUGIN_HOOKS['config_page']['dynamicfields'] = 'front/config.form.php';

   if (!Plugin::isPluginActive('dynamicfields')) {
      return;
   }

   $glpiVersion = defined('GLPI_VERSION') ? GLPI_VERSION : '10.0.0';
   $is_glpi11 = version_compare($glpiVersion, '11.0', '>=');
   $is_glpi10 = defined('GLPI_VERSION') && version_compare(GLPI_VERSION, '11.0', '<');

   // GLPI 10 / Formcreator 2.13.x integration
   if ($is_glpi10 && Plugin::isPluginActive('formcreator')) {
      $PLUGIN_HOOKS['formcreator_get_question_types']['dynamicfields']
         = 'plugin_dynamicfields_get_question_types';
      $PLUGIN_HOOKS['add_css']['dynamicfields']        = 'css/dynamicfields.css';
      $PLUGIN_HOOKS['add_javascript']['dynamicfields'] = 'js/dynamicfields.js';
   }

   // GLPI 11 native forms integration
   if ($is_glpi11) {
      $PLUGIN_HOOKS['add_css']['dynamicfields']        = 'css/dynamicfields.css';
      $PLUGIN_HOOKS['add_javascript']['dynamicfields'] = ['js/dynamicfields.js', 'js/dynamicfields_glpi11.js'];

      // Register the native question type
      $qtFile = __DIR__ . '/inc/glpi11/questiontype11.class.php';
      $cfgFile = __DIR__ . '/inc/glpi11/questionextradataconfig.class.php';
      if (is_file($cfgFile) && is_file($qtFile) && class_exists('Glpi\\Form\\QuestionType\\QuestionTypesManager')) {
         require_once $cfgFile;
         require_once $qtFile;
         if (class_exists('PluginDynamicfieldsQuestiontype11')) {
            \Glpi\Form\QuestionType\QuestionTypesManager::getInstance()
               ->registerPluginQuestionType(new PluginDynamicfieldsQuestiontype11());
         }
      }
   }
}

function plugin_version_dynamicfields() {
   // GLPI compatibility: min 10.0.0 / max 12.0, where 'max' is an exclusive
   // upper bound in GLPI plugin requirements, i.e. GLPI 10.x and 11.x.
   // This is equivalent to dynamicfields.xml declaring the catalog
   // compatibilities ~10.0.0 and ~11.0.0 for version 2.0.0.
   $requirements = [
      'glpi' => [
         'min' => '10.0.0',
         'max' => '12.0',
      ],
      'php' => [
         'min' => '8.0.0',
      ],
   ];

   // Formcreator is only required on GLPI 10.x
   if (defined('GLPI_VERSION') && version_compare(GLPI_VERSION, '11.0', '<')) {
      $requirements['plugins'] = [
         'formcreator' => [
            'min' => '2.13.0',
         ],
      ];
   }

   return [
      'name'         => __('Campos Dinâmicos Formulário', 'dynamicfields'),
      'version'      => PLUGIN_DYNAMICFIELDS_VERSION,
      'author'       => 'Leewan Meneses',
      'license'      => 'GPLv2+',
      'homepage'     => 'https://github.com/l33one/glpi-plugin-dynamicfield',
      'requirements' => $requirements,
   ];
}

function plugin_check_prerequisites_dynamicfields() {
   if (!is_dir(GLPI_ROOT . '/plugins/dynamicfields')) {
      echo __('The plugin directory must be named "dynamicfields", so install the plugin under plugins/dynamicfields.', 'dynamicfields');
      return false;
   }

   $glpiVersion = defined('GLPI_VERSION') ? GLPI_VERSION : '10.0.0';
   $is_glpi11 = version_compare($glpiVersion, '11.0', '>=');

   if ($is_glpi11) {
      // Native GLPI 11 forms mode: no Formcreator/patch required
      if (!class_exists('Glpi\\Form\\QuestionType\\QuestionTypeInterface')) {
         echo __('GLPI 11 form API not found.', 'dynamicfields');
         return false;
      }
      return true;
   }

   // GLPI 10 mode: requires Formcreator + patch
   if (!class_exists('PluginFormcreatorAbstractField')) {
      echo __('The Formcreator plugin must be installed and active (version 2.13 or above).', 'dynamicfields');
      return false;
   }

   if (!method_exists('PluginFormcreatorFields', 'getExternalTypes')) {
      echo __('Formcreator is not patched to accept external question types. Apply the patch with: php plugins/dynamicfields/patches/apply.php', 'dynamicfields');
      return false;
   }

   return true;
}

function plugin_check_config_dynamicfields($verbose = false) {
   if (!Plugin::isPluginActive('dynamicfields')) {
      return true;
   }

   $glpiVersion = defined('GLPI_VERSION') ? GLPI_VERSION : '10.0.0';
   $is_glpi11 = version_compare($glpiVersion, '11.0', '>=');
   if ($is_glpi11) {
      if (!class_exists('Glpi\\Form\\QuestionType\\QuestionTypesManager')) {
         if ($verbose) {
            echo __('GLPI 11 form API not found.', 'dynamicfields');
         }
         return false;
      }
      $types = \Glpi\Form\QuestionType\QuestionTypesManager::getInstance()->getQuestionTypes();
      foreach ($types as $type) {
         if ($type instanceof PluginDynamicfieldsQuestiontype11) {
            return true;
         }
      }
      if ($verbose) {
         echo __('The question type "Campo Dinâmico" is not registered.', 'dynamicfields');
      }
      return false;
   }

   // GLPI 10 / Formcreator
   if (class_exists('PluginFormcreatorFields') && method_exists('PluginFormcreatorFields', 'getTypes')) {
      $types = PluginFormcreatorFields::getTypes();
      if (!isset($types['dynamic'])) {
         if ($verbose) {
            echo __('The question type "Campo Dinâmico" is not registered.', 'dynamicfields');
         }
         return false;
      }
   }
   return true;
}

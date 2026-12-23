<?php

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

define('PLUGIN_DYNAMICFIELDS_VERSION', '3.0.0');
define('PLUGIN_DYNAMICFIELDS_ROOT', __DIR__);

function plugin_init_dynamicfields() {
   global $PLUGIN_HOOKS;

   $PLUGIN_HOOKS['csrf_compliant']['dynamicfields'] = true;
   $PLUGIN_HOOKS['config_page']['dynamicfields'] = 'front/config.form.php';

   if (!Plugin::isPluginActive('dynamicfields')) {
      return;
   }

   // GLPI 11 native forms integration (the only supported mode since 3.0.0)
   $PLUGIN_HOOKS['add_css']['dynamicfields']        = 'css/dynamicfields.css';
   $PLUGIN_HOOKS['add_javascript']['dynamicfields'] = 'js/dynamicfields_glpi11.js';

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

function plugin_version_dynamicfields() {
   return [
      'name'         => __('Campos Dinâmicos Formulário', 'dynamicfields'),
      'version'      => PLUGIN_DYNAMICFIELDS_VERSION,
      'author'       => 'Leewan Meneses',
      'license'      => 'GPLv2+',
      'homepage'     => 'https://github.com/l33one/glpi-plugin-dynamicfield',
      'requirements' => [
         'glpi' => [
            'min' => '11.0.0',
            'max' => '12.0',
         ],
         'php' => [
            'min' => '8.0.0',
         ],
      ],
   ];
}

function plugin_check_prerequisites_dynamicfields() {
   if (!is_dir(GLPI_ROOT . '/plugins/dynamicfields')) {
      echo __('The plugin directory must be named "dynamicfields", so install the plugin under plugins/dynamicfields.', 'dynamicfields');
      return false;
   }

   if (!class_exists('Glpi\\Form\\QuestionType\\QuestionTypeInterface')) {
      echo __('GLPI 11 form API not found.', 'dynamicfields');
      return false;
   }
   return true;
}

function plugin_check_config_dynamicfields($verbose = false) {
   if (!Plugin::isPluginActive('dynamicfields')) {
      return true;
   }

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

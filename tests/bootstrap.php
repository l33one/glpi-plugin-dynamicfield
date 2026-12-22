<?php

$GLOBALS['df_test_booted'] = false;
$GLOBALS['df_fixture_questions'] = [];
$GLOBALS['df_fixture_sections'] = [];
$GLOBALS['df_fixture_forms'] = [];
$GLOBALS['df_fixture_locations'] = [];
$GLOBALS['df_fixture_users'] = [];
$GLOBALS['df_fixture_formcreator_forms'] = [];
$GLOBALS['df_fixture_formcreator_sections'] = [];
$GLOBALS['df_fixture_formcreator_questions'] = [];

function df_test_boot(): void {
   if ($GLOBALS['df_test_booted']) {
      return;
   }

   $root = getenv('GLPI_ROOT') ?: '/var/www/glpi';
   $configFile = getenv('GLPI_CONFIG_DB') ?: (is_file('/var/glpi/config/config_db.php') ? '/var/glpi/config/config_db.php' : $root . '/config/config_db.php');

   require_once $root . '/vendor/autoload.php';
   if (!defined('GLPI_CONFIG_DIR')) {
      define('GLPI_CONFIG_DIR', dirname($configFile));
   }
   if (!defined('GLPI_ROOT')) {
      define('GLPI_ROOT', $root);
   }
   if (!defined('GLPI_PLUGINS_DIRECTORIES')) {
      define('GLPI_PLUGINS_DIRECTORIES', [$root . '/plugins']);
   }
   if (!class_exists('DBmysql') && is_file($root . '/inc/includes.php')) {
      require_once $root . '/inc/includes.php';
   }
   require_once $configFile;

   global $DB;
   if (!is_object($DB)) {
      if (class_exists('DB')) {
         $DB = new DB();
      } elseif (class_exists('DBmysql')) {
         $DB = new DBmysql();
      }
   }
   if (is_object($DB) && method_exists($DB, 'connect')) {
      $DB->connect();
   }

   $pluginDir = dirname(__DIR__);
   require_once $pluginDir . '/inc/helper.class.php';
   if (class_exists('Glpi\\Form\\QuestionType\\AbstractQuestionType')) {
      if (is_file($pluginDir . '/inc/glpi11/questionextradataconfig.class.php')) {
         require_once $pluginDir . '/inc/glpi11/questionextradataconfig.class.php';
      }
      if (is_file($pluginDir . '/inc/glpi11/questiontype11.class.php')) {
         require_once $pluginDir . '/inc/glpi11/questiontype11.class.php';
      }
   }

   $GLOBALS['df_test_booted'] = true;
   register_shutdown_function('df_test_cleanup_fixtures');
}

function df_db() {
   global $DB;
   return $DB;
}

function df_assert_true($condition, string $message): void {
   if (!$condition) {
      fwrite(STDERR, "FAIL: " . $message . "\n");
      exit(1);
   }
   echo "OK: " . $message . "\n";
}

function df_assert_same($expected, $actual, string $message): void {
   if ($expected !== $actual) {
      fwrite(STDERR, "FAIL: " . $message . "\n");
      fwrite(STDERR, "expected: " . var_export($expected, true) . "\n");
      fwrite(STDERR, "actual: " . var_export($actual, true) . "\n");
      exit(1);
   }
   echo "OK: " . $message . "\n";
}

function df_skip(string $message): void {
   echo "SKIP: " . $message . "\n";
   exit(0);
}

function df_uuid(string $prefix): string {
   return $prefix . '-' . bin2hex(random_bytes(10));
}

function df_insert(string $table, array $data): int {
   $DB = df_db();
   $DB->insert($table, $data);
   return (int)$DB->insertId();
}

function df_create_location_fixture(string $name, array $extraFields = []): int {
   $data = array_merge([
      'entities_id' => 0,
      'is_recursive' => 0,
      'name' => $name,
      'completename' => $name,
      'level' => 1,
      'date_creation' => date('Y-m-d H:i:s'),
   ], $extraFields);
   $id = df_insert('glpi_locations', $data);
   $GLOBALS['df_fixture_locations'][] = $id;
   return $id;
}

function df_create_form_fixture(string $name): array {
   $uuid = df_uuid('df-test');
   $formId = df_insert('glpi_forms_forms', [
      'uuid' => $uuid,
      'name' => $name,
      'entities_id' => 0,
      'is_recursive' => 0,
      'is_active' => 1,
      'is_deleted' => 0,
      'is_draft' => 0,
      'render_layout' => '',
      'submit_button_visibility_strategy' => '',
      'submit_button_conditions' => '[]',
      'date_creation' => date('Y-m-d H:i:s'),
   ]);
   $GLOBALS['df_fixture_forms'][] = $formId;
   df_insert('glpi_forms_accesscontrols_formaccesscontrols', [
      'forms_forms_id' => $formId,
      'strategy' => 'Glpi\\Form\\AccessControl\\ControlType\\AllowList',
      'config' => json_encode(['user_ids' => ['all'], 'group_ids' => [], 'profile_ids' => []]),
      'is_active' => 1,
   ]);

   $sectionUuid = $uuid . '-section';
   $sectionId = df_insert('glpi_forms_sections', [
      'uuid' => $sectionUuid,
      'forms_forms_id' => $formId,
      'name' => 'Section',
      'rank' => 1,
      'conditions' => '[]',
   ]);
   $GLOBALS['df_fixture_sections'][] = $sectionId;

   $sourceId = df_insert_question_fixture(
      $sectionId,
      $sectionUuid,
      'Location source',
      'Glpi\\Form\\QuestionType\\QuestionTypeItemDropdown',
      ['itemtype' => 'Location', 'categories_filter' => [], 'root_items_id' => 0, 'subtree_depth' => 0, 'selectable_tree_root' => false],
      1
   );
   $dynamicId = df_insert_question_fixture(
      $sectionId,
      $sectionUuid,
      'Dynamic 1',
      'PluginDynamicfieldsQuestiontype11',
      ['source_question_id' => $sourceId, 'attribute' => 'name'],
      2
   );
   $dynamic2Id = df_insert_question_fixture(
      $sectionId,
      $sectionUuid,
      'Dynamic 2',
      'PluginDynamicfieldsQuestiontype11',
      ['source_question_id' => $sourceId, 'attribute' => 'completename'],
      3
   );
   $lateSourceId = df_insert_question_fixture(
      $sectionId,
      $sectionUuid,
      'Late source',
      'Glpi\\Form\\QuestionType\\QuestionTypeItemDropdown',
      ['itemtype' => 'Location', 'categories_filter' => [], 'root_items_id' => 0, 'subtree_depth' => 0, 'selectable_tree_root' => false],
      4
   );

   return [
      'uuid' => $uuid,
      'section_uuid' => $sectionUuid,
      'form_id' => $formId,
      'section_id' => $sectionId,
      'source_id' => $sourceId,
      'dynamic_id' => $dynamicId,
      'dynamic2_id' => $dynamic2Id,
      'late_source_id' => $lateSourceId,
   ];
}

function df_insert_question_fixture(int $sectionId, string $sectionUuid, string $name, string $type, array $extraData, int $rank): int {
   $id = df_insert('glpi_forms_questions', [
      'uuid' => df_uuid('df-test-q'),
      'forms_sections_id' => $sectionId,
      'forms_sections_uuid' => $sectionUuid,
      'name' => $name,
      'type' => $type,
      'is_mandatory' => 0,
      'vertical_rank' => $rank,
      'extra_data' => json_encode($extraData, JSON_UNESCAPED_UNICODE),
      'visibility_strategy' => '',
      'conditions' => '[]',
      'validation_strategy' => '',
      'validation_conditions' => '[]',
   ]);
   $GLOBALS['df_fixture_questions'][] = $id;
   return $id;
}

function df_create_user_fixture(string $password, int $profileId = 1): array {
   $name = 'df_test_' . bin2hex(random_bytes(6));
   $userId = df_insert('glpi_users', [
      'name' => $name,
      'password' => password_hash($password, PASSWORD_DEFAULT),
      'authtype' => 1,
      'is_active' => 1,
      'entities_id' => 0,
      'date_creation' => date('Y-m-d H:i:s'),
   ]);
   df_insert('glpi_profiles_users', [
      'users_id' => $userId,
      'profiles_id' => $profileId,
      'entities_id' => 0,
      'is_recursive' => 1,
      'is_dynamic' => 0,
   ]);
   $GLOBALS['df_fixture_users'][] = $userId;
   return ['id' => $userId, 'name' => $name, 'password' => $password];
}

function df_create_formcreator_fixture(string $name, bool $withDynamic = false, int $accessRights = 2): array {
   $formId = df_insert('glpi_plugin_formcreator_forms', [
      'name' => $name,
      'entities_id' => 0,
      'is_recursive' => 0,
      'access_rights' => $accessRights,
      'is_active' => 1,
      'language' => '',
      'is_deleted' => 0,
      'is_visible' => 1,
      'show_rule' => 1,
      'uuid' => df_uuid('df-fc-form'),
   ]);
   $GLOBALS['df_fixture_formcreator_forms'][] = $formId;

   $sectionId = df_insert('glpi_plugin_formcreator_sections', [
      'name' => 'Section',
      'plugin_formcreator_forms_id' => $formId,
      'order' => 1,
      'show_rule' => 1,
      'uuid' => df_uuid('df-fc-section'),
   ]);
   $GLOBALS['df_fixture_formcreator_sections'][] = $sectionId;

   $sourceId = df_insert('glpi_plugin_formcreator_questions', [
      'name' => 'Location source',
      'plugin_formcreator_sections_id' => $sectionId,
      'fieldtype' => 'glpiselect',
      'required' => 0,
      'show_empty' => 0,
      'itemtype' => 'Location',
      'row' => 0,
      'col' => 0,
      'width' => 0,
      'show_rule' => 1,
      'uuid' => df_uuid('df-fc-question'),
   ]);
   $GLOBALS['df_fixture_formcreator_questions'][] = $sourceId;

   $dynamicId = 0;
   if ($withDynamic) {
      $dynamicId = df_insert('glpi_plugin_formcreator_questions', [
         'name' => 'Dynamic multi',
         'plugin_formcreator_sections_id' => $sectionId,
         'fieldtype' => 'dynamic',
         'required' => 0,
         'show_empty' => 0,
         'row' => 0,
         'col' => 0,
         'width' => 0,
         'show_rule' => 1,
         'uuid' => df_uuid('df-fc-dynamic'),
      ]);
      $GLOBALS['df_fixture_formcreator_questions'][] = $dynamicId;
      df_insert('glpi_plugin_dynamicfields_sourcequestionparameters', [
         'plugin_formcreator_questions_id' => $dynamicId,
         'fieldname' => 'source_question',
         'values' => (string)$sourceId,
         'uuid' => df_uuid('df-fc-source-param'),
      ]);
      df_insert('glpi_plugin_dynamicfields_attributeparameters', [
         'plugin_formcreator_questions_id' => $dynamicId,
         'fieldname' => 'attribute',
         'values' => 'name',
         'uuid' => df_uuid('df-fc-attribute-param'),
      ]);
   }

   return [
      'form_id' => $formId,
      'section_id' => $sectionId,
      'source_id' => $sourceId,
      'dynamic_id' => $dynamicId,
   ];
}

function df_test_cleanup_fixtures(): void {
   if (!isset($GLOBALS['df_fixture_forms'])) {
      return;
   }
   $DB = df_db();
   if (!is_object($DB)) {
      return;
   }

   try {
      foreach ($GLOBALS['df_fixture_questions'] as $id) {
         $DB->delete('glpi_forms_questions', ['id' => $id]);
      }
      foreach ($GLOBALS['df_fixture_sections'] as $id) {
         $DB->delete('glpi_forms_sections', ['id' => $id]);
      }
      foreach ($GLOBALS['df_fixture_forms'] as $id) {
         $DB->delete('glpi_forms_accesscontrols_formaccesscontrols', ['forms_forms_id' => $id]);
         $DB->delete('glpi_forms_forms', ['id' => $id]);
      }
      foreach ($GLOBALS['df_fixture_users'] as $id) {
         $DB->delete('glpi_profiles_users', ['users_id' => $id]);
         $DB->delete('glpi_users', ['id' => $id]);
      }
      foreach ($GLOBALS['df_fixture_locations'] as $id) {
         $DB->delete('glpi_locations', ['id' => $id]);
      }
      if ($DB->tableExists('glpi_plugin_formcreator_questions')) {
         foreach ($GLOBALS['df_fixture_formcreator_questions'] as $id) {
            if ($DB->tableExists('glpi_plugin_dynamicfields_sourcequestionparameters')) {
               $DB->delete('glpi_plugin_dynamicfields_sourcequestionparameters', ['plugin_formcreator_questions_id' => $id]);
            }
            if ($DB->tableExists('glpi_plugin_dynamicfields_attributeparameters')) {
               $DB->delete('glpi_plugin_dynamicfields_attributeparameters', ['plugin_formcreator_questions_id' => $id]);
            }
            $DB->delete('glpi_plugin_formcreator_questions', ['id' => $id]);
         }
         foreach ($GLOBALS['df_fixture_formcreator_sections'] as $id) {
            $DB->delete('glpi_plugin_formcreator_sections', ['id' => $id]);
         }
         foreach ($GLOBALS['df_fixture_formcreator_forms'] as $id) {
            $DB->delete('glpi_plugin_formcreator_forms', ['id' => $id]);
         }
      }
   } catch (\Throwable $e) {
   }
}

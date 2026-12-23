<?php
/*
 * -------------------------------------------------------------------------
 *  GLPI Plugin "Campos Dinâmicos Formulário" (dynamicfields)
 *  -------------------------------------------------------------------------
 *  Install/uninstall hooks.
 *
 *  Since 3.0.0 the plugin supports GLPI 11 native forms only: the question
 *  configuration lives in the native form extra_data JSON and the attribute
 *  policy in GLPI Config, so the plugin owns no tables. The install hook
 *  only drops the legacy Formcreator parameter tables left over from
 *  versions <= 2.0.0 (GLPI 10 support was removed; stay on 2.0.0 there).
 *  -------------------------------------------------------------------------
 *  LICENSE: GPL-2.0+
 *  -------------------------------------------------------------------------
 */

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

/**
 * Legacy tables created by versions <= 2.0.0 for the Formcreator question
 * parameters. Nothing in the GLPI 11 native mode reads them.
 */
function plugin_dynamicfields_legacy_tables(): array {
   return [
      'glpi_plugin_dynamicfields_sourcequestionparameters',
      'glpi_plugin_dynamicfields_attributeparameters',
   ];
}

function plugin_dynamicfields_drop_legacy_tables(): bool {
   global $DB;

   foreach (plugin_dynamicfields_legacy_tables() as $table) {
      if ($DB->tableExists($table)) {
         $result = $DB->doQuery("DROP TABLE `$table`;");
         if ($result === false || $result === null) {
            Toolbox::logInFile('php-errors.log', sprintf("Dynamicfields DB error: %s\n", $DB->error()));
            throw new \RuntimeException('Database error during plugin operation: ' . $DB->error());
         }
      }
   }

   return true;
}

/**
 * Install hook
 *
 * No tables to create (see file header); removes legacy Formcreator
 * parameter tables when upgrading from <= 2.0.0.
 *
 * @return boolean
 */
function plugin_dynamicfields_install() {
   return plugin_dynamicfields_drop_legacy_tables();
}

/**
 * Uninstall hook
 *
 * Removes the legacy tables if they still exist. The attribute policy
 * stored in GLPI Config (plugin:Dynamicfields) is left untouched, like
 * other plugins' settings.
 *
 * @return boolean
 */
function plugin_dynamicfields_uninstall() {
   return plugin_dynamicfields_drop_legacy_tables();
}

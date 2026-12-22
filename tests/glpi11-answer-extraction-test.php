<?php

// Regression test for issue #13: GLPI 11 native forms submit answers with
// flat `answers_<question_id>` keys, so prepareEndUserAnswer() must find the
// source answer there — reading only $_POST['answers'] resolved empty values
// and dynamic fields were persisted blank in the destination ticket.

require_once __DIR__ . '/bootstrap.php';
df_test_boot();

$sourceId = 7;

// Flat GLPI 11 payload, scalar item id.
df_assert_same(
   42,
   PluginDynamicfieldsHelper::extractItemsIdFromAnswer(
      PluginDynamicfieldsHelper::extractSourceAnswer(['answers_7' => '42'], $sourceId)
   ),
   'flat answers_<id> scalar payload resolves items_id'
);

// Flat GLPI 11 payload, nested items_id.
df_assert_same(
   42,
   PluginDynamicfieldsHelper::extractItemsIdFromAnswer(
      PluginDynamicfieldsHelper::extractSourceAnswer(['answers_7' => ['items_id' => '42']], $sourceId)
   ),
   'flat answers_<id>[items_id] payload resolves items_id'
);

// Legacy nested answers array still works.
df_assert_same(
   42,
   PluginDynamicfieldsHelper::extractItemsIdFromAnswer(
      PluginDynamicfieldsHelper::extractSourceAnswer(['answers' => [7 => ['items_id' => 42]]], $sourceId)
   ),
   'nested answers[<id>] payload resolves items_id'
);

// Prepared item answer list shape.
df_assert_same(
   42,
   PluginDynamicfieldsHelper::extractItemsIdFromAnswer(
      PluginDynamicfieldsHelper::extractSourceAnswer(
         ['answers_7' => [['itemtype' => 'Computer', 'items_id' => 42]]],
         $sourceId
      )
   ),
   'prepared item answer list resolves items_id'
);

// Missing source answer resolves to 0 (empty dynamic value), never another question.
df_assert_same(
   0,
   PluginDynamicfieldsHelper::extractItemsIdFromAnswer(
      PluginDynamicfieldsHelper::extractSourceAnswer(['answers_8' => '42'], $sourceId)
   ),
   'answer of another question is not used'
);

echo "GLPI11 ANSWER EXTRACTION TEST OK\n";

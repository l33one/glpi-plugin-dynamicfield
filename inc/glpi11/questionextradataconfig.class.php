<?php

use Glpi\DBAL\JsonFieldInterface;

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginDynamicfieldsQuestionExtraDataConfig implements JsonFieldInterface
{
   public const SOURCE_QUESTION_ID = 'source_question_id';
   public const ATTRIBUTE          = 'attribute';

   public function __construct(
      private int $source_question_id = 0,
      private string $attribute = ''
   ) {}

   public static function jsonDeserialize(array $data): self {
      $attr = (string)($data[self::ATTRIBUTE] ?? '');
      if ($attr !== '' && !preg_match('/^[a-z0-9_]+$/', $attr)) {
         $attr = '';
      }
      return new self(
         source_question_id: (int)($data[self::SOURCE_QUESTION_ID] ?? 0),
         attribute: $attr,
      );
   }

   public function jsonSerialize(): array {
      return [
         self::SOURCE_QUESTION_ID => $this->source_question_id,
         self::ATTRIBUTE          => $this->attribute,
      ];
   }

   public function getSourceQuestionId(): int {
      return $this->source_question_id;
   }

   public function getAttribute(): string {
      return $this->attribute;
   }
}

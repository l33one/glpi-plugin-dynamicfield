<?php

use Glpi\DBAL\JsonFieldInterface;

if (!defined('GLPI_ROOT')) {
   die("Sorry. You can't access this file directly");
}

class PluginDynamicfieldsQuestionExtraDataConfig implements JsonFieldInterface
{
   public const SOURCE_QUESTION_ID = 'source_question_id';
   public const ATTRIBUTE          = 'attribute';
   public const ATTRIBUTES         = 'attributes';
   public const SEPARATOR          = 'separator';
   public const FALLBACK           = 'fallback';
   public const TEMPLATE           = 'template';

   public function __construct(
      private int $source_question_id = 0,
      private string $attribute = '',
      private array $attributes = [],
      private string $separator = ' - ',
      private string $fallback = '',
      private string $template = ''
   ) {
      if (empty($this->attributes) && $this->attribute !== '') {
         $this->attributes = [$this->attribute];
      }
      if ($this->attribute === '' && !empty($this->attributes)) {
         $this->attribute = (string)$this->attributes[0];
      }
   }

   public static function jsonDeserialize(array $data): self {
      if (class_exists('PluginDynamicfieldsHelper')) {
         $config = PluginDynamicfieldsHelper::normalizeDynamicFieldConfig($data);
         return new self(
            source_question_id: $config['source_question_id'],
            attribute: $config['attribute'],
            attributes: $config['attributes'],
            separator: $config['separator'],
            fallback: $config['fallback'],
            template: $config['template'],
         );
      }
      $attributes = $data[self::ATTRIBUTES] ?? [];
      if (!is_array($attributes)) {
         $attributes = [];
      }
      $attribute = (string)($data[self::ATTRIBUTE] ?? '');
      if (empty($attributes) && $attribute !== '') {
         $attributes = [$attribute];
      }
      return new self(
         source_question_id: (int)($data[self::SOURCE_QUESTION_ID] ?? 0),
         attribute: $attribute,
         attributes: $attributes,
      );
   }

   public function jsonSerialize(): array {
      return [
         self::SOURCE_QUESTION_ID => $this->source_question_id,
         self::ATTRIBUTE          => $this->attribute,
         self::ATTRIBUTES         => $this->attributes,
         self::SEPARATOR          => $this->separator,
         self::FALLBACK           => $this->fallback,
         self::TEMPLATE           => $this->template,
      ];
   }

   public function getSourceQuestionId(): int {
      return $this->source_question_id;
   }

   public function getAttribute(): string {
      return $this->attribute;
   }

   public function getAttributes(): array {
      return $this->attributes;
   }

   public function getSeparator(): string {
      return $this->separator;
   }

   public function getFallback(): string {
      return $this->fallback;
   }

   public function getTemplate(): string {
      return $this->template;
   }
}

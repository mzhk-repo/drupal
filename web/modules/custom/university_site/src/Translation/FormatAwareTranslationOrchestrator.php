<?php

declare(strict_types=1);

namespace Drupal\university_site\Translation;

use Drupal\ai_translate\EntityTranslationOrchestratorInterface;
use Drupal\ai_translate\EntityTranslationResult;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Enforces text format access before AI translation.
 */
final class FormatAwareTranslationOrchestrator implements EntityTranslationOrchestratorInterface {

  public function __construct(
    private readonly EntityTranslationOrchestratorInterface $inner,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function checkTranslateAccess(
    ContentEntityInterface $entity,
    AccountInterface $account,
    string $langTo,
  ): AccessResultInterface {
    $access = $this->inner->checkTranslateAccess($entity, $account, $langTo);
    if (!$access->isAllowed()) {
      return $access;
    }

    foreach ($entity->getFields() as $field) {
      if (!$field->getFieldDefinition()->isTranslatable()) {
        continue;
      }
      foreach ($field->getValue() as $values) {
        $format = is_array($values) ? ($values['format'] ?? NULL) : NULL;
        if (is_string($format) && $format !== '') {
          $access = $access->andIf(
            AccessResult::allowedIfHasPermission($account, 'use text format ' . $format),
          );
          if (!$access->isAllowed()) {
            return $access;
          }
        }
      }
    }

    return $access;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveSourceEntity(ContentEntityInterface $entity, string $langFrom): ContentEntityInterface {
    return $this->inner->resolveSourceEntity($entity, $langFrom);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-return list<array<string, mixed>>
   */
  public function extractTextMetadata(ContentEntityInterface $entity): array {
    return $this->inner->extractTextMetadata($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $singleField
   * @phpstan-param array<string, mixed> $entityContext
   *
   * @phpstan-return array<string, mixed>|null
   */
  public function translateTextMetadataItem(
    array $singleField,
    LanguageInterface $langFrom,
    LanguageInterface $langTo,
    array $entityContext = [],
  ): ?array {
    return $this->inner->translateTextMetadataItem($singleField, $langFrom, $langTo, $entityContext);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param list<array<string, mixed>> $processedTranslations
   * @phpstan-param string[] $failures
   */
  public function saveTranslatedEntity(
    ContentEntityInterface $entity,
    string $langTo,
    array $processedTranslations,
    array $failures = [],
  ): EntityTranslationResult {
    return $this->inner->saveTranslatedEntity($entity, $langTo, $processedTranslations, $failures);
  }

  /**
   * {@inheritdoc}
   */
  public function translateEntity(ContentEntityInterface $entity, string $langFrom, string $langTo): EntityTranslationResult {
    return $this->inner->translateEntity($entity, $langFrom, $langTo);
  }

}

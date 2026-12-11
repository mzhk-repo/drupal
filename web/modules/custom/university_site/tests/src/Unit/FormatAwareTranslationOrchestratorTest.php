<?php

declare(strict_types=1);

namespace Drupal\Tests\university_site\Unit;

use Drupal\ai_translate\EntityTranslationOrchestratorInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\university_site\Translation\FormatAwareTranslationOrchestrator;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests AI translation access to restricted text formats.
 */
#[Group('university_site')]
final class FormatAwareTranslationOrchestratorTest extends UnitTestCase {

  /**
   * Rejects a text format that the account cannot use.
   */
  public function testDeniesUnauthorizedTextFormat(): void {
    $orchestrator = $this->createSubject();

    self::assertFalse($orchestrator->checkTranslateAccess(
      $this->createEntity('full_html'),
      $this->createAccount('full_html', FALSE),
      'en',
    )->isAllowed());
  }

  /**
   * Keeps AI translation available for permitted text formats.
   */
  public function testAllowsAuthorizedTextFormat(): void {
    $orchestrator = $this->createSubject();

    self::assertTrue($orchestrator->checkTranslateAccess(
      $this->createEntity('basic_html'),
      $this->createAccount('basic_html', TRUE),
      'en',
    )->isAllowed());
  }

  /**
   * Builds the decorated orchestrator with an allowed inner result.
   */
  private function createSubject(): FormatAwareTranslationOrchestrator {
    $inner = $this->createMock(EntityTranslationOrchestratorInterface::class);
    $inner->method('checkTranslateAccess')->willReturn(AccessResult::allowed());
    return new FormatAwareTranslationOrchestrator($inner);
  }

  /**
   * Builds an account with the requested text format permission.
   */
  private function createAccount(string $format, bool $allowed): AccountInterface {
    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')
      ->with('use text format ' . $format)
      ->willReturn($allowed);
    return $account;
  }

  /**
   * Builds an entity containing one translatable formatted text field.
   */
  private function createEntity(string $format): ContentEntityInterface {
    $definition = $this->createMock(FieldDefinitionInterface::class);
    $definition->method('isTranslatable')->willReturn(TRUE);
    $field = $this->createMock(FieldItemListInterface::class);
    $field->method('getFieldDefinition')->willReturn($definition);
    $field->method('getValue')->willReturn([
      [
        'value' => '<p>Example</p>',
        'format' => $format,
      ],
    ]);
    $entity = $this->createMock(ContentEntityInterface::class);
    $entity->method('getFields')->willReturn([$field]);
    return $entity;
  }

}

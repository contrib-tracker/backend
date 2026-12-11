<?php

declare(strict_types=1);

namespace Drupal\Tests\ct_manager\Unit;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\ct_manager\ContributionTrackerStorage;
use Drupal\ct_manager\Data\CodeContribution;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * Tests how contributions are turned into nodes.
 *
 * @group ct_manager
 * @coversDefaultClass \Drupal\ct_manager\ContributionTrackerStorage
 */
class ContributionTrackerStorageTest extends TestCase {

  /**
   * The values the storage last created a node with.
   *
   * @var array
   */
  private array $createdValues = [];

  /**
   * Builds a storage service whose node storage records what it creates.
   */
  private function storage(): ContributionTrackerStorage {
    $nodeStorage = $this->createMock(EntityStorageInterface::class);
    $nodeStorage->method('create')->willReturnCallback(function (array $values) {
      $this->createdValues = $values;
      return $this->createMock(Node::class);
    });

    $termQuery = $this->createMock(QueryInterface::class);
    $termQuery->method('accessCheck')->willReturnSelf();
    $termQuery->method('condition')->willReturnSelf();
    $termQuery->method('execute')->willReturn([7 => 7]);
    $term = $this->createMock(Term::class);
    $term->method('id')->willReturn(7);
    $termStorage = $this->createMock(EntityStorageInterface::class);
    $termStorage->method('getQuery')->willReturn($termQuery);
    $termStorage->method('load')->willReturn($term);

    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturnMap([
      ['node', $nodeStorage],
      ['taxonomy_term', $termStorage],
    ]);

    return new ContributionTrackerStorage($entityTypeManager, $this->createMock(LoggerChannelInterface::class));
  }

  /**
   * Saves a contribution with the given title and description.
   */
  private function save(string $title, string $description): void {
    $contribution = (new CodeContribution($title, 'https://example.com/c/1', new \DateTimeImmutable('2024-01-01')))
      ->setDescription($description)
      ->setProject('Example');
    $issueNode = $this->createMock(Node::class);
    $issueNode->method('getTitle')->willReturn('The issue');
    $this->storage()->saveCodeContribution($contribution, $issueNode, $this->createMock(User::class));
  }

  /**
   * @covers ::saveCodeContribution
   */
  public function testKeepsTheTitleTheSourceGave(): void {
    $this->save('Fix the thing', '<p>A long description that is not the title.</p>');
    $this->assertSame('Fix the thing', $this->createdValues['title']);
  }

  /**
   * @covers ::saveCodeContribution
   */
  public function testNamesAnUntitledContributionAfterItsIssue(): void {
    $this->save('', '');
    $this->assertSame('Comment on The issue', $this->createdValues['title']);
  }

  /**
   * @covers ::saveCodeContribution
   */
  public function testUsesAShortDescriptionAsTheTitle(): void {
    $this->save('', '<p>Looks good to me.</p>');
    $this->assertSame('Looks good to me.', $this->createdValues['title']);
  }

  /**
   * @covers ::saveCodeContribution
   */
  public function testTruncatesALongDescriptionWithoutSplittingCharacters(): void {
    $this->save('', '<p>' . str_repeat('é', 200) . '</p>');
    $title = $this->createdValues['title'];
    $this->assertSame(80, mb_strlen($title));
    $this->assertSame(str_repeat('é', 79) . '…', $title);
  }

}

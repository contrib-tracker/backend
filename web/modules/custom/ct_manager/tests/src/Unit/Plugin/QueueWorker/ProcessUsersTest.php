<?php

declare(strict_types=1);

namespace Drupal\Tests\ct_manager\Unit\Plugin\QueueWorker;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\ct_manager\ContributionProcessQueueItem;
use Drupal\ct_manager\ContributionSourceInterface;
use Drupal\ct_manager\ContributionSourcePluginManager;
use Drupal\ct_manager\ContributionTrackerStorage;
use Drupal\ct_manager\Data\CodeContribution;
use Drupal\ct_manager\Data\Issue;
use Drupal\ct_manager\Notification\SlackNotifier;
use Drupal\ct_manager\Plugin\QueueWorker\ProcessUsers;
use Drupal\node\Entity\Node;
use Drupal\user\Entity\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests the queue worker that saves each user's contributions.
 *
 * @group ct_manager
 * @coversDefaultClass \Drupal\ct_manager\Plugin\QueueWorker\ProcessUsers
 */
class ProcessUsersTest extends TestCase {

  /**
   * The storage the worker saves into.
   *
   * @var \Drupal\ct_manager\ContributionTrackerStorage&\PHPUnit\Framework\MockObject\MockObject
   */
  private ContributionTrackerStorage&MockObject $storage;

  /**
   * The notifier the worker announces recent contributions through.
   *
   * @var \Drupal\ct_manager\Notification\SlackNotifier&\PHPUnit\Framework\MockObject\MockObject
   */
  private SlackNotifier&MockObject $notifier;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->storage = $this->createMock(ContributionTrackerStorage::class);
    $this->notifier = $this->createMock(SlackNotifier::class);
  }

  /**
   * Runs the worker for one user against a source returning the given data.
   */
  private function process(?array $issues, ?array $contributions): void {
    $source = $this->createMock(ContributionSourceInterface::class);
    $source->method('isUserValid')->willReturn(TRUE);
    $source->method('getUserIssues')->willReturn($issues);
    $source->method('getUserCodeContributions')->willReturn($contributions);

    $pluginManager = $this->createMock(ContributionSourcePluginManager::class);
    $pluginManager->method('createInstance')->with('test_source')->willReturn($source);

    $user = $this->createMock(User::class);
    $user->method('getAccountName')->willReturn('contributor');

    $worker = new ProcessUsers(
      [],
      'ct_manager_process_users',
      [],
      $pluginManager,
      $this->storage,
      $this->createMock(LoggerChannelInterface::class),
      $this->notifier,
    );
    $worker->processItem(new ContributionProcessQueueItem('test_source', $user));
  }

  /**
   * Builds a contribution too old to be announced.
   */
  private function contribution(string $url): CodeContribution {
    return new CodeContribution('A patch', $url, new \DateTimeImmutable('2024-01-01'));
  }

  /**
   * A source with no issues, such as drupal.org, still has its work saved.
   *
   * @covers ::processItem
   */
  public function testSavesCodeContributionsWhenTheSourceHasNoIssues(): void {
    $contribution = $this->contribution('https://www.drupal.org/project/drupal/issues/1#comment-2');
    $this->storage->method('getNodeForCodeContribution')->willReturn(NULL);
    $this->storage->method('getOrCreateIssueNode')->willReturn($this->createMock(Node::class));

    $this->storage->expects($this->never())->method('saveIssue');
    $this->storage->expects($this->once())
      ->method('saveCodeContribution')
      ->with($contribution);
    $this->notifier->expects($this->never())->method('send');

    $this->process([], [$contribution]);
  }

  /**
   * A source with issues and no code contributions has its issues saved.
   *
   * @covers ::processItem
   */
  public function testSavesIssuesWhenTheSourceHasNoCodeContributions(): void {
    $issue = new Issue('An issue', 'https://github.com/example/project/issues/1');
    $this->storage->method('getNodeForIssue')->willReturn(NULL);

    $this->storage->expects($this->once())->method('saveIssue')->with($issue);
    $this->storage->expects($this->never())->method('saveCodeContribution');

    $this->process([$issue], []);
  }

  /**
   * A source that returns nothing at all, not even a list, saves nothing.
   *
   * @covers ::processItem
   */
  public function testSavesNothingWhenTheSourceReturnsNoLists(): void {
    $this->storage->expects($this->never())->method('saveIssue');
    $this->storage->expects($this->never())->method('saveCodeContribution');

    $this->process(NULL, NULL);
  }

  /**
   * Saving stops at the first contribution that is already stored.
   *
   * @covers ::processItem
   */
  public function testStopsAtTheFirstStoredCodeContribution(): void {
    $new = $this->contribution('https://www.drupal.org/project/drupal/issues/1#comment-3');
    $stored = $this->contribution('https://www.drupal.org/project/drupal/issues/1#comment-2');
    $older = $this->contribution('https://www.drupal.org/project/drupal/issues/1#comment-1');
    $this->storage->method('getOrCreateIssueNode')->willReturn($this->createMock(Node::class));
    $this->storage->method('getNodeForCodeContribution')->willReturnCallback(
      fn (string $url) => $url === $stored->getUrl() ? $this->createMock(Node::class) : NULL,
    );

    $this->storage->expects($this->once())
      ->method('saveCodeContribution')
      ->with($new);

    $this->process([], [$new, $stored, $older]);
  }

}

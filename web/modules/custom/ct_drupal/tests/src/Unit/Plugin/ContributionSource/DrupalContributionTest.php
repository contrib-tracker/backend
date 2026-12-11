<?php

declare(strict_types=1);

namespace Drupal\Tests\ct_drupal\Unit\Plugin\ContributionSource;

use Drupal\ct_drupal\Plugin\ContributionSource\DrupalContribution;
use Drupal\ct_manager\Data\CodeContribution;
use Drupal\ct_manager\Data\Issue;
use Drupal\user\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * Tests the message announcing a drupal.org contribution.
 *
 * @group ct_drupal
 * @coversDefaultClass \Drupal\ct_drupal\Plugin\ContributionSource\DrupalContribution
 */
class DrupalContributionTest extends TestCase {

  /**
   * Builds the message for a contribution with the given description.
   */
  private function message(string $description, int $files = 0, int $patches = 0, string $status = ''): string {
    $contribution = (new CodeContribution('A comment', 'https://www.drupal.org/node/1#comment-2', new \DateTimeImmutable('2024-01-01')))
      ->setAccountUrl('https://www.drupal.org/user/3')
      ->setDescription($description)
      ->setProject('Drupal core')
      ->setProjectUrl('https://www.drupal.org/project/drupal')
      ->setIssue(new Issue('An issue', 'https://www.drupal.org/node/1'))
      ->setFilesCount($files)
      ->setPatchCount($patches)
      ->setStatus($status);
    $user = $this->createMock(User::class);
    $user->method('getDisplayName')->willReturn('Contributor');

    // The message is built from its arguments alone.
    $plugin = (new \ReflectionClass(DrupalContribution::class))->newInstanceWithoutConstructor();
    return $plugin->getNotificationMessage($contribution, $user);
  }

  /**
   * @covers ::getNotificationMessage
   */
  public function testQuotesAShortCommentInFull(): void {
    $this->assertSame(
      '<a href="https://www.drupal.org/user/3">Contributor</a> posted a comment on <a href="https://www.drupal.org/node/1#comment-2">An issue</a> in project <a href="https://www.drupal.org/project/drupal">Drupal core</a>.' . "\nLooks good to me.",
      $this->message('<p>Looks good to me.</p>'),
    );
  }

  /**
   * @covers ::getNotificationMessage
   */
  public function testTruncatesALongCommentAtAWordBoundary(): void {
    [, $quote] = explode("\n", $this->message('<p>' . str_repeat('word ', 40) . '</p>'));
    $this->assertLessThanOrEqual(80, mb_strlen($quote));
    $this->assertStringEndsWith('word…', $quote);
  }

  /**
   * @covers ::getNotificationMessage
   */
  public function testMentionsFilesAndStatusBeforeTheFullStop(): void {
    [$sentence] = explode("\n", $this->message('', 3, 1, 'Needs review'));
    $this->assertStringEndsWith('</a> with 3 files (1 patch(es)) and changed the status to Needs review.', $sentence);
  }

}

<?php

declare(strict_types=1);

namespace Drupal\Tests\ct_github\Unit\Plugin\ContributionSource;

use Drupal\ct_github\Plugin\ContributionSource\GithubContribution;
use Drupal\ct_manager\Data\CodeContribution;
use Drupal\ct_manager\Data\Issue;
use Drupal\user\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * Tests the message announcing a GitHub contribution.
 *
 * @group ct_github
 * @coversDefaultClass \Drupal\ct_github\Plugin\ContributionSource\GithubContribution
 */
class GithubContributionTest extends TestCase {

  /**
   * Builds the message for a contribution with the given description.
   */
  private function message(string $description): string {
    $contribution = (new CodeContribution('A commit', 'https://github.com/drupal/drupal/commit/abc', new \DateTimeImmutable('2024-01-01')))
      ->setAccountUrl('https://www.github.com/octocat')
      ->setDescription($description)
      ->setProject('drupal')
      ->setProjectUrl('https://github.com/drupal/drupal')
      ->setIssue(new Issue('A pull request', 'https://github.com/drupal/drupal/pull/1'));
    $user = $this->createMock(User::class);
    $user->method('getDisplayName')->willReturn('Contributor');

    // The message is built from its arguments alone.
    $plugin = (new \ReflectionClass(GithubContribution::class))->newInstanceWithoutConstructor();
    return $plugin->getNotificationMessage($contribution, $user);
  }

  /**
   * @covers ::getNotificationMessage
   */
  public function testQuotesAShortDescriptionInFull(): void {
    $this->assertSame(
      '<a href="https://www.github.com/octocat">Contributor</a> posted a comment on <a href="https://github.com/drupal/drupal/commit/abc">A pull request</a> in project <a href="https://github.com/drupal/drupal">drupal</a>.' . "\nFix the thing",
      $this->message('Fix the thing'),
    );
  }

  /**
   * @covers ::getNotificationMessage
   */
  public function testTruncatesALongDescriptionAtAWordBoundary(): void {
    [, $quote] = explode("\n", $this->message(str_repeat('word ', 40)));
    $this->assertLessThanOrEqual(80, mb_strlen($quote));
    $this->assertStringEndsWith('word…', $quote);
  }

  /**
   * @covers ::getNotificationMessage
   */
  public function testAContributionWithoutADescriptionHasNoQuote(): void {
    $this->assertStringEndsWith("</a>.\n", $this->message(''));
  }

}

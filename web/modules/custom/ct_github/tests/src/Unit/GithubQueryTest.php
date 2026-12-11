<?php

declare(strict_types=1);

namespace Drupal\Tests\ct_github\Unit;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\ct_github\GithubQuery;
use PHPUnit\Framework\TestCase;

/**
 * Tests the GraphQL query sent to GitHub.
 *
 * @group ct_github
 * @coversDefaultClass \Drupal\ct_github\GithubQuery
 */
class GithubQueryTest extends TestCase {

  /**
   * Builds the query service with the given token.
   */
  private function query(string $token): GithubQuery {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('github_auth_token')->willReturn($token);
    $configFactory = $this->createMock(ConfigFactory::class);
    $configFactory->method('get')->with('ct_github.settings')->willReturn($config);
    return new GithubQuery($configFactory, $this->createMock(CacheBackendInterface::class));
  }

  /**
   * The username reaches GitHub as a variable, never as part of the query.
   *
   * @covers ::getQuery
   */
  public function testTheQueryTakesTheUsernameAsAVariable(): void {
    $query = $this->query('')->getQuery();
    $this->assertStringContainsString('query($login: String!)', $query);
    $this->assertStringContainsString('user(login: $login)', $query);
    $this->assertStringNotContainsString('login: "', $query);
  }

  /**
   * Without a token nothing is asked of GitHub.
   *
   * @covers ::getUserContributions
   * @covers ::isUserValid
   */
  public function testWithoutATokenNoUserIsValidAndNothingIsFetched(): void {
    $query = $this->query('');
    $this->assertFalse($query->isUserValid('octocat'));
    $this->assertNull($query->getUserContributions('octocat'));
  }

}

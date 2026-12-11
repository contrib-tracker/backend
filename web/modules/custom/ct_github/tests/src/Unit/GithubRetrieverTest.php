<?php

declare(strict_types=1);

namespace Drupal\Tests\ct_github\Unit;

use Drupal\ct_github\GithubQuery;
use Drupal\ct_github\GithubRetriever;
use PHPUnit\Framework\TestCase;

/**
 * Tests how a GitHub response is turned into issues and contributions.
 *
 * @group ct_github
 * @coversDefaultClass \Drupal\ct_github\GithubRetriever
 */
class GithubRetrieverTest extends TestCase {

  /**
   * Builds a retriever for "octocat" over the given GitHub response.
   */
  private function retriever(?array $response): GithubRetriever {
    $query = $this->createMock(GithubQuery::class);
    $query->method('getUserContributions')->with('octocat')->willReturn($response);
    return new GithubRetriever($query, 'octocat');
  }

  /**
   * Builds a response holding the given parts of the user object.
   */
  private function response(array $issues = [], array $pullRequests = [], array $comments = []): array {
    return [
      'data' => [
        'user' => [
          'issues' => ['nodes' => $issues],
          'pullRequests' => ['nodes' => $pullRequests],
          'issueComments' => ['nodes' => $comments],
        ],
      ],
    ];
  }

  /**
   * Builds a commit node as it appears inside a pull request.
   *
   * The overrides replace individual fields of the commit.
   */
  private function commit(string $sha, ?string $authorLogin, array $overrides = []): array {
    return [
      'commit' => $overrides + [
        'repository' => ['name' => 'drupal', 'url' => 'https://github.com/drupal/drupal'],
        'url' => "https://github.com/drupal/drupal/commit/$sha",
        'committedDate' => '2024-05-01T10:00:00Z',
        'authoredByCommitter' => TRUE,
        'author' => ['user' => $authorLogin === NULL ? NULL : ['login' => $authorLogin]],
        'message' => "Subject of $sha\n\nBody.",
      ],
    ];
  }

  /**
   * Builds a pull request node holding the given commits.
   */
  private function pullRequest(array $commits): array {
    return [
      'url' => 'https://github.com/drupal/drupal/pull/1',
      'title' => 'A pull request',
      'commits' => ['nodes' => $commits],
    ];
  }

  /**
   * @covers ::getIssues
   * @covers ::getCodeContributions
   */
  public function testReturnsEmptyListsWhenThereIsNoResponse(): void {
    $retriever = $this->retriever(NULL);
    $this->assertSame([], $retriever->getIssues());
    $this->assertSame([], $retriever->getCodeContributions());
  }

  /**
   * @covers ::getIssues
   * @covers ::getCodeContributions
   */
  public function testReturnsEmptyListsWhenGithubDoesNotKnowTheUser(): void {
    $retriever = $this->retriever(['data' => ['user' => NULL], 'errors' => [['type' => 'NOT_FOUND']]]);
    $this->assertSame([], $retriever->getIssues());
    $this->assertSame([], $retriever->getCodeContributions());
  }

  /**
   * GitHub puts NULL where the token may not read a node.
   *
   * @covers ::getIssues
   * @covers ::getCodeContributions
   */
  public function testLeavesOutNodesTheTokenMayNotRead(): void {
    $retriever = $this->retriever($this->response(
      issues: [NULL, ['title' => 'A bug', 'url' => 'https://github.com/drupal/drupal/issues/7']],
      pullRequests: [NULL, $this->pullRequest([NULL, $this->commit('abc', 'octocat')])],
      comments: [NULL],
    ));

    $this->assertCount(1, $retriever->getIssues());
    $this->assertCount(1, $retriever->getCodeContributions());
  }

  /**
   * @covers ::getIssues
   */
  public function testReturnsTheIssuesTheUserOpened(): void {
    $issues = $this->retriever($this->response(issues: [
      ['title' => 'A bug', 'url' => 'https://github.com/drupal/drupal/issues/7'],
    ]))->getIssues();

    $this->assertCount(1, $issues);
    $this->assertSame('A bug', $issues[0]->getTitle());
    $this->assertSame('https://github.com/drupal/drupal/issues/7', $issues[0]->getUrl());
  }

  /**
   * The project is the repository the commit is in, whoever owns it.
   *
   * @covers ::getCodeContributions
   */
  public function testLinksACommitToTheRepositoryItIsIn(): void {
    $contributions = $this->retriever($this->response(pullRequests: [
      $this->pullRequest([$this->commit('abc', 'octocat')]),
    ]))->getCodeContributions();

    $this->assertCount(1, $contributions);
    $this->assertSame('Subject of abc', $contributions[0]->getTitle());
    $this->assertSame('drupal', $contributions[0]->getProject());
    $this->assertSame('https://github.com/drupal/drupal', $contributions[0]->getProjectUrl());
    $this->assertSame('https://github.com/drupal/drupal/pull/1', $contributions[0]->getIssue()->getUrl());
  }

  /**
   * Other people's commits in the user's pull request are not the user's.
   *
   * @covers ::getCodeContributions
   */
  public function testCreditsOnlyCommitsTheUserWrote(): void {
    $contributions = $this->retriever($this->response(pullRequests: [
      $this->pullRequest([
        $this->commit('mine', 'OctoCat'),
        $this->commit('theirs', 'someone-else'),
        $this->commit('unlinked-own', NULL),
        $this->commit('unlinked-applied', NULL, ['authoredByCommitter' => FALSE]),
      ]),
    ]))->getCodeContributions();

    $urls = array_map(fn ($contribution) => $contribution->getUrl(), $contributions);
    sort($urls);
    $this->assertSame([
      'https://github.com/drupal/drupal/commit/mine',
      'https://github.com/drupal/drupal/commit/unlinked-own',
    ], $urls);
  }

  /**
   * @covers ::getCodeContributions
   */
  public function testReturnsCommentsWithTheirRepositoryNewestFirst(): void {
    $comment = fn (int $number, string $date) => [
      'url' => "https://github.com/symfony/symfony/issues/3#issuecomment-$number",
      'body' => 'A comment',
      'createdAt' => $date,
      'issue' => [
        'url' => 'https://github.com/symfony/symfony/issues/3',
        'title' => 'An issue',
        'repository' => ['name' => 'symfony', 'url' => 'https://github.com/symfony/symfony'],
      ],
    ];
    $contributions = $this->retriever($this->response(comments: [
      $comment(1, '2024-01-01T00:00:00Z'),
      $comment(2, '2024-03-01T00:00:00Z'),
    ]))->getCodeContributions();

    $this->assertCount(2, $contributions);
    $this->assertStringEndsWith('issuecomment-2', $contributions[0]->getUrl());
    $this->assertSame('Comment on An issue', $contributions[0]->getTitle());
    $this->assertSame('https://github.com/symfony/symfony', $contributions[0]->getProjectUrl());
  }

}

<?php

declare(strict_types=1);

namespace Drupal\ct_github;

use Drupal\ct_manager\Data\CodeContribution;
use Drupal\ct_manager\Data\Issue;

/**
 * Github retriever class.
 *
 * This class is responsible for retrieving data from Github API and
 * provide methods to return information relevant to the application.
 */
class GithubRetriever {

  /**
   * Github query.
   *
   * @var \Drupal\ct_github\GithubQuery
   */
  protected $query;

  /**
   * Github username.
   *
   * @var string
   */
  protected $username;

  /**
   * ContributionRetriever constructor.
   *
   * @param \Drupal\ct_github\GithubQuery $query
   *   The github query service.
   * @param string $user
   *   The user name.
   */
  public function __construct(GithubQuery $query, string $user) {
    $this->query = $query;
    $this->username = $user;
  }

  /**
   * Returns what GitHub knows about the user's activity.
   *
   * @return array
   *   The "user" object of the response, with issues, pullRequests and
   *   issueComments. Empty when there is no token or no such user.
   */
  protected function getUserContributions(): array {
    $response = $this->query->getUserContributions($this->username);
    return $response['data']['user'] ?? [];
  }

  /**
   * Returns the nodes of one connection in the response.
   *
   * GitHub returns NULL in place of a node the token may not read, such as
   * one in an organisation that enforces single sign-on. Those are left out.
   */
  protected function nodes(?array $connection): array {
    return array_values(array_filter($connection['nodes'] ?? []));
  }

  /**
   * Get issues for user.
   *
   * @return \Drupal\ct_manager\Data\Issue[]
   *   The issues the user opened, newest first.
   */
  public function getIssues(): array {
    return array_map(
      fn (array $issue) => new Issue($issue['title'], $issue['url']),
      $this->nodes($this->getUserContributions()['issues'] ?? NULL),
    );
  }

  /**
   * Whether the user wrote the given commit.
   *
   * A pull request also lists commits by other people: merges from the base
   * branch, and commits from co-contributors. When the commit's author has no
   * GitHub account linked, fall back to whether the author also committed it.
   */
  protected function isAuthoredByUser(array $commit): bool {
    $login = $commit['author']['user']['login'] ?? NULL;
    if ($login === NULL) {
      return (bool) ($commit['authoredByCommitter'] ?? FALSE);
    }
    return strcasecmp($login, $this->username) === 0;
  }

  /**
   * Get PR commits and issue comments for user.
   *
   * @return \Drupal\ct_manager\Data\CodeContribution[]
   *   The user's commits in their pull requests and their comments, newest
   *   first.
   */
  public function getCodeContributions(): array {
    $userContributions = $this->getUserContributions();
    $codeContribution = [];
    // Get all commits associated with the user and set the title accodingly.
    foreach ($this->nodes($userContributions['pullRequests'] ?? NULL) as $data) {
      foreach ($this->nodes($data['commits']) as $node) {
        if ($this->isAuthoredByUser($node['commit'])) {
          $message = explode("\n", $node['commit']['message']);
          $title = reset($message);
          $url = $node['commit']['url'];
          $date = new \DateTimeImmutable($node['commit']['committedDate']);
          $commit = (new CodeContribution($title, $url, $date))
            ->setAccountUrl('https://www.github.com/' . $this->username)
            ->setDescription($node['commit']['message'])
            ->setProject($node['commit']['repository']['name'])
            ->setProjectUrl($node['commit']['repository']['url'])
            ->setIssue(new Issue($data['title'], $data['url']))
            ->setPatchCount(1);
          $codeContribution[$url] = $commit;
        }
      }
    }

    // Get all comments from PRs and issues associated with the user.
    foreach ($this->nodes($userContributions['issueComments'] ?? NULL) as $node) {
      $title = 'Comment on ' . $node['issue']['title'];
      $url = $node['url'];
      $date = new \DateTimeImmutable($node['createdAt']);
      $comment = (new CodeContribution($title, $url, $date))
        ->setAccountUrl('https://www.github.com/' . $this->username)
        ->setProject($node['issue']['repository']['name'])
        ->setProjectUrl($node['issue']['repository']['url'])
        ->setIssue(new Issue($node['issue']['title'], $node['issue']['url']));
      $codeContribution[$url] = $comment;
    }

    // Contribution Storage in ct_manager expects this array to be sorted
    // in descending order.
    $codeContribution = array_values($codeContribution);
    usort(
      $codeContribution,
      // phpcs:ignore
      fn(CodeContribution $first, CodeContribution $second) => $second->getDate()->getTimestamp() <=> $first->getDate()->getTimestamp()
    );
    return $codeContribution;
  }

}

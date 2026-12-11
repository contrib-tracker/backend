<?php

declare(strict_types=1);

namespace Drupal\ct_github;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactory;
use Github\AuthMethod;
use Github\Client;

/**
 * Github Query Class.
 *
 * This class is responsible for constructing a GraphQL query
 * and making API requests of Issues, Issue Comments and
 * Pull Requests.
 */
class GithubQuery {

  /**
   * Establish connection to client.
   *
   * @var \Github\Client
   */
  protected $client;

  /**
   * Cache backend service.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected $cache;

  /**
   * The most recent response from GitHub, keyed by the username it is for.
   *
   * @var array
   */
  protected array $lastResponse = [];

  /**
   * Set authentication token to access GitHub API.
   *
   * @param \Drupal\Core\Config\ConfigFactory $config_factory
   *   The config factory.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cacheBackend
   *   The injected cache backend service.
   */
  public function __construct(ConfigFactory $config_factory, CacheBackendInterface $cacheBackend) {
    $config = $config_factory->get('ct_github.settings');
    $token = (string) $config->get('github_auth_token');
    $this->client = NULL;
    if (strlen($token) >= 40) {
      $this->client = new Client();
      $this->client->authenticate(tokenOrLogin: $token, authMethod: AuthMethod::ACCESS_TOKEN);
    }
    $this->cache = $cacheBackend;
  }

  /**
   * Whether a usable GitHub token is configured.
   *
   * Without one nothing can be fetched from GitHub.
   */
  public function hasToken(): bool {
    return $this->client !== NULL;
  }

  /**
   * GraphQL query to get contributions associated with a user.
   *
   * The username is passed separately, as the $login variable, and never
   * written into the query: users choose their own GitHub username.
   *
   * @return string
   *   Github Graphql query object
   */
  public function getQuery(): string {
    $query = <<<'QUERY'
                  query($login: String!) {
                    user(login: $login) {
                      issues(first: 100, orderBy: {field: CREATED_AT, direction: DESC}) {
                        nodes {
                          url
                          title
                        }
                      }
                      pullRequests(first: 100, orderBy: {field: CREATED_AT, direction: DESC}) {
                        nodes {
                          url
                          title
                          commits(last: 100) {
                            nodes {
                              commit {
                                repository {
                                  name
                                  url
                                }
                                url
                                committedDate
                                authoredByCommitter
                                author {
                                  user {
                                    login
                                  }
                                }
                                message
                              }
                            }
                          }
                        }
                      }
                      issueComments(last: 100) {
                        nodes {
                          url
                          body
                          createdAt
                          issue {
                            url
                            title
                            repository {
                              name
                              url
                            }
                          }
                        }
                      }
                    }
                  }
                QUERY;

    return $query;
  }

  /**
   * Check username validity.
   */
  public function isUserValid(string $username): bool {
    $cid = 'ct_github:user:' . $username;
    if ($this->client === NULL) {
      return FALSE;
    }
    $cache = $this->cache->get($cid);
    if ($cache) {
      return $cache->data == 'valid';
    }
    $userContributions = $this->getUserContributions($username);
    if (!isset($userContributions['data']['user'])) {
      $this->cache->set($cid, 'invalid');
      return FALSE;
    }
    $this->cache->set($cid, 'valid');
    return TRUE;
  }

  /**
   * API request to get user contributions.
   */
  public function getUserContributions(string $username) {
    if ($this->client === NULL) {
      return NULL;
    }
    // Checking that a user is valid and fetching their contributions are the
    // same request, made one after the other. Keep the last response so the
    // second one costs nothing.
    if (!isset($this->lastResponse[$username])) {
      $this->lastResponse = [
        $username => $this->client->api('graphql')->execute($this->getQuery(), ['login' => $username]),
      ];
    }
    return $this->lastResponse[$username];
  }

}

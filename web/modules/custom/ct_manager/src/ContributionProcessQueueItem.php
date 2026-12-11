<?php

declare(strict_types=1);

namespace Drupal\ct_manager;

/**
 * A queued request to fetch one user's contributions from one source.
 *
 * It holds the user's id rather than the user, so that the queue stores a
 * few bytes per item and the worker sees the user as it is when it runs.
 */
class ContributionProcessQueueItem {

  public function __construct(
    protected readonly string $pluginId,
    protected readonly int $uid,
  ) {}

  /**
   * Returns the id of the contribution source plugin.
   */
  public function getPluginId(): string {
    return $this->pluginId;
  }

  /**
   * Returns the id of the user whose contributions are fetched.
   */
  public function getUid(): int {
    return $this->uid;
  }

}

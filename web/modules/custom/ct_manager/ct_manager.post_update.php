<?php

/**
 * @file
 * Post update functions for the ct_manager module.
 */

declare(strict_types=1);

/**
 * Empty the contribution queue, whose items changed from users to user ids.
 */
function ct_manager_post_update_clear_queue_of_user_entities(): void {
  \Drupal::queue('ct_manager_process_users')->deleteQueue();
}

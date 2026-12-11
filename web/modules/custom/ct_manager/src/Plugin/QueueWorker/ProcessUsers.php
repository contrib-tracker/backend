<?php

declare(strict_types=1);

namespace Drupal\ct_manager\Plugin\QueueWorker;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\ct_manager\ContributionSourcePluginManager;
use Drupal\ct_manager\ContributionTrackerStorage;
use Drupal\ct_manager\Data\Issue;
use Drupal\ct_manager\Notification\SlackNotifier;
use Drupal\user\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Processes users for individual plugin implementations.
 *
 * @QueueWorker(
 *   id = "ct_manager_process_users",
 *   title = @Translation("Process users for each plugin implementation of
 *   ct_manager"), cron = {"time" = 600}
 * )
 */
class ProcessUsers extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  /**
   * Contribution plugin manager.
   *
   * @var \Drupal\ct_manager\ContributionSourcePluginManager
   */
  protected $pluginManager;

  /**
   * Contribution manager service.
   *
   * @var \Drupal\ct_manager\ContributionTrackerStorage
   */
  protected $contribStorage;

  /**
   * The logger interface.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected $logger;

  /**
   * Slack notifier.
   *
   * @var \Drupal\ct_manager\Notification\SlackNotifier
   */
  protected $slackNotifier;

  /**
   * Entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $pluginId, $pluginDefinition, ContributionSourcePluginManager $pluginManager, ContributionTrackerStorage $contribStorage, LoggerChannelInterface $logger, SlackNotifier $slackNotifier, EntityTypeManagerInterface $entityTypeManager, TimeInterface $time) {
    parent::__construct($configuration, $pluginId, $pluginDefinition);

    $this->pluginManager = $pluginManager;
    $this->contribStorage = $contribStorage;
    $this->logger = $logger;
    $this->slackNotifier = $slackNotifier;
    $this->entityTypeManager = $entityTypeManager;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $pluginId, $pluginDefinition) {
    return new static(
      $configuration,
      $pluginId,
      $pluginDefinition,
      $container->get('plugin.manager.contribution_plugin_manager'),
      $container->get('ct_manager.contribution_storage'),
      $container->get('logger.channel.ct_manager'),
      $container->get('ct_manager.slack_notifier'),
      $container->get('entity_type.manager'),
      $container->get('datetime.time')
    );
  }

  /**
   * Collects user contribution and stores it.
   *
   * A failure is logged and the item is dropped, not left in the queue: cron
   * queues every user again once the queue is empty, so the user is retried
   * then, and an item that fails every time cannot hold the queue up.
   */
  public function processItem($data) {
    /** @var \Drupal\ct_manager\ContributionProcessQueueItem $data */
    $plugin_id = $data->getPluginId();
    /** @var \Drupal\user\Entity\User|null $user */
    $user = $this->entityTypeManager->getStorage('user')->load($data->getUid());
    if (!$user) {
      // The account was deleted after it was queued.
      return;
    }

    try {
      $this->saveContributions($plugin_id, $user);
    }
    catch (\Throwable $e) {
      $this->logger->error('Could not save @plugin contributions for @user: @message', [
        '@plugin' => $plugin_id,
        '@user' => $user->getAccountName(),
        '@message' => $e->getMessage(),
        'exception' => $e,
      ]);
    }
  }

  /**
   * Fetches one user's contributions from one source and saves the new ones.
   */
  protected function saveContributions(string $plugin_id, User $user): void {
    /** @var \Drupal\ct_manager\ContributionSourceInterface $plugin_instance */
    $plugin_instance = $this->pluginManager->createInstance($plugin_id);
    if (!($plugin_instance->isUserValid($user))) {
      $this->logger->notice('@plugin username for @username is invalid.', ['@plugin' => $plugin_id, '@username' => $user->getAccountName()]);
      return;
    }

    // A source may have issues, code contributions, both or neither, and may
    // return NULL instead of an empty list. Neither list decides whether the
    // other is saved.
    $issues = $plugin_instance->getUserIssues($user) ?? [];
    $comments = $plugin_instance->getUserCodeContributions($user) ?? [];

    $this->logger->notice('Saving @plugin issues for @user', ['@plugin' => $plugin_id, '@user' => $user->getAccountName()]);
    /** @var \Drupal\ct_manager\Data\Issue $issue */
    foreach ($issues as $issue) {
      if ($this->contribStorage->getNodeForIssue($issue->getUrl())) {
        $this->logger->notice('Skipping issue @issue, and all after it.', ['@issue' => $issue->getUrl()]);
        break;
      }
      $this->contribStorage->saveIssue($issue);
    }

    $this->logger->notice('Saving @plugin code contributions for @user', ['@plugin' => $plugin_id, '@user' => $user->getAccountName()]);
    /** @var \Drupal\ct_manager\Data\CodeContribution $comment */
    foreach ($comments as $comment) {
      if ($this->contribStorage->getNodeForCodeContribution($comment->getUrl())) {
        $this->logger->notice('Skipping code contribution @comment, and all after it.', ['@comment' => $comment->getUrl()]);
        break;
      }
      $issue = $comment->getIssue() ?: new Issue("(no issue)", "https://contrib.axelerant.com");
      $issueNode = $this->contribStorage->getOrCreateIssueNode($issue);
      $this->contribStorage->saveCodeContribution($comment, $issueNode, $user);
      if ($comment->getDate()->getTimestamp() >= $this->time->getCurrentTime() - 3600) {
        $notificationMessage = $plugin_instance->getNotificationMessage($comment, $user);
        $this->slackNotifier->send($notificationMessage);
      }
    }
  }

}

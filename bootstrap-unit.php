<?php

/**
 * @file
 * A fast bootstrap file for unit tests.
 */

use weitzman\DrupalTestTraits\AddPsr4;

[$finder, $class_loader] = AddPsr4::add();
$root = $finder->getDrupalRoot();

// Register more namespaces, as needed.
foreach (['ct_drupal', 'ct_github', 'ct_manager'] as $module) {
  $class_loader->addPsr4("Drupal\\$module\\", "$root/modules/custom/$module/src");
  $class_loader->addPsr4("Drupal\\Tests\\$module\\", "$root/modules/custom/$module/tests/src");
}

// Core modules whose entity classes the unit tests mock.
$class_loader->addPsr4('Drupal\node\\', "$root/core/modules/node/src");
$class_loader->addPsr4('Drupal\taxonomy\\', "$root/core/modules/taxonomy/src");
$class_loader->addPsr4('Drupal\user\\', "$root/core/modules/user/src");

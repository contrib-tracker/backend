<?php

/**
 * @file
 * A fast bootstrap file for unit tests.
 */

use weitzman\DrupalTestTraits\AddPsr4;

[$finder, $class_loader] = AddPsr4::add();
$root = $finder->getDrupalRoot();

// Register more namespaces, as needed.
$class_loader->addPsr4('Drupal\ct_manager\\', "$root/modules/custom/ct_manager/src");
$class_loader->addPsr4('Drupal\Tests\ct_manager\\', "$root/modules/custom/ct_manager/tests/src");

// Core modules whose entity classes the unit tests mock.
$class_loader->addPsr4('Drupal\node\\', "$root/core/modules/node/src");
$class_loader->addPsr4('Drupal\taxonomy\\', "$root/core/modules/taxonomy/src");
$class_loader->addPsr4('Drupal\user\\', "$root/core/modules/user/src");

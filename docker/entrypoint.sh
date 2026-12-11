#!/bin/sh
# Entrypoint of the production image.
#
# 1. Unless AUTO_DEPLOY=false, updates an installed site (site-deploy). An
#    empty database is left alone for an import.
# 2. Hands over to the base image's entrypoint, which starts FrankenPHP.
#
# The site is updated before the web server starts, so a container whose
# update fails never becomes healthy and Coolify keeps the previous one.
set -eu

if [ "${AUTO_DEPLOY:-true}" = "true" ]; then
  # The basic-auth password is not needed for this; keep it out of drush.
  (unset BASIC_AUTH_PASSWORD; /usr/local/bin/site-deploy)
fi

exec docker-drupal-entrypoint "$@"

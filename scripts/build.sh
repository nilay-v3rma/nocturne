#!/bin/sh
# Build installable zip files from the last commit into dist/.
set -eu
mkdir -p dist
git archive --format=zip --prefix=nocturne-core/ -o dist/nocturne-core.zip HEAD:wp-content/plugins/nocturne-core -- . ':(exclude)tests'
git archive --format=zip --prefix=nocturne-theme/ -o dist/nocturne-theme.zip HEAD:wp-content/themes/nocturne-theme
(cd dist && sha256sum nocturne-core.zip nocturne-theme.zip | tee SHA256SUMS)

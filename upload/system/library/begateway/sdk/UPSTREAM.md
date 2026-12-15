Bundled from https://github.com/begateway/begateway-api-php
Version: 5.1.1
Commit: b3bba2f2405bf8b7efa2bbc1aa2187b007050ebc

lib/, LICENSE, VERSION and composer.json are unchanged upstream files.
vendor/ is generated with `composer dump-autoload --no-dev --optimize` in this directory.
There are no third-party runtime PHP dependencies. Keep the upstream MIT license in distributions.

To update: replace upstream files from a reviewed pinned release, regenerate the autoloader,
then run the module regression and live tests. Requires PHP >= 7.3, curl, json, mbstring.
Do not enable SDK debug logging: it logs shop keys and full request/response data.

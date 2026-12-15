# Changelog

## [1.3.0](https://github.com/metafori-studio/collection-toolbox-backend/compare/archeo-v1.2.2...archeo-v1.3.0) (2026-12-09)


### Features

* **archeo:** implement permission system with enums and update policies ([6ac4806](https://github.com/metafori-studio/collection-toolbox-backend/commit/6ac48060cf58001506bfa11ffe903054bbfc1ad6))
* **core:** implement per-user preferred locale selection with middleware and localized notifications ([755cadb](https://github.com/metafori-studio/collection-toolbox-backend/commit/755cadb25f15eec8348fd80fb1c751e4ea21d793))


### Bug Fixes

* **archeo:** clear permission cache after seeding ([a685185](https://github.com/metafori-studio/collection-toolbox-backend/commit/a685185aa8a2f5a1c76a14d921b7a6d4b13b3eac))
* **archeo:** remove empty disk env vars from .env.example ([ea12caf](https://github.com/metafori-studio/collection-toolbox-backend/commit/ea12caf9e20e0e04d21f2de945fa20855dfdf886))
* bump frankenphp to 1.13.2 ([0fd078a](https://github.com/metafori-studio/collection-toolbox-backend/commit/0fd078afc6fb4336f762b0a9a0ee212a5a2d6eb9))
* bump frankenphp to 1.13.2 ([1c0d484](https://github.com/metafori-studio/collection-toolbox-backend/commit/1c0d48460ca314d90c42af0e2bc984b6797b9904))
* cast temporary_url_default_lifetime to integer in media library configs ([3e25461](https://github.com/metafori-studio/collection-toolbox-backend/commit/3e254611c4f6ee7809ecfb659652084e2c454868))
* cast temporary_url_default_lifetime to integer in media library configs ([4156d88](https://github.com/metafori-studio/collection-toolbox-backend/commit/4156d88dac6eb8a7571dfae80bc40c75042068cd))
* **ci:** cache image based on commit sha, not branch ([8f4a193](https://github.com/metafori-studio/collection-toolbox-backend/commit/8f4a193a3dbd35ee26e575678ad811bd15f02bd4))


### Miscellaneous Chores

* update frankenphp images to 1.13.6 ([c39d46a](https://github.com/metafori-studio/collection-toolbox-backend/commit/c39d46a53bb2f9dc1c4b48ac746a91d03cba49fb))
* update spatie/laravel-medialibrary ([e098300](https://github.com/metafori-studio/collection-toolbox-backend/commit/e098300fab1a511c726c1296d89379f520933c72))

## [1.2.2](https://github.com/metafori-studio/collection-toolbox-backend/compare/archeo-v1.2.1...archeo-v1.2.2) (2026-07-18)


### Bug Fixes

* **archeo:** remove watermark from resources ([08ff170](https://github.com/metafori-studio/collection-toolbox-backend/commit/08ff170cc0cb866e26024a980bd05f2f50ae9f4e))

## [1.2.1](https://github.com/metafori-studio/collection-toolbox-backend/compare/archeo-v1.2.0...archeo-v1.2.1) (2026-06-25)


### Miscellaneous Chores

* **archeo:** remove node.js dependencies ([22fc382](https://github.com/metafori-studio/collection-toolbox-backend/commit/22fc3825d449842ed5e3cf4bce27b4fbb35d8cc9))
* remove dependency on node.js ([bc68743](https://github.com/metafori-studio/collection-toolbox-backend/commit/bc68743dea930713fab2ae7f9bca635254ce7d0a))

## [1.2.0](https://github.com/metafori-studio/collection-toolbox-backend/compare/archeo-v1.1.0...archeo-v1.2.0) (2026-06-16)


### Features

* add initial feature tests for archeo and etno applications ([30698b6](https://github.com/metafori-studio/collection-toolbox-backend/commit/30698b6cd353868bf8074cd4fa4c7bc9219f43e1))
* lookup for autoload, cleanup justfiles ([1379731](https://github.com/metafori-studio/collection-toolbox-backend/commit/1379731f4168fbd24ee4058e27e3f9cb569ca47c))
* move npm packages, clean composer scripts ([a45aa4e](https://github.com/metafori-studio/collection-toolbox-backend/commit/a45aa4ea014470cacf5a8d4d48b71d81eca3aa95))


### Bug Fixes

* remove VITE_REMOTE_URL from builds ([#171](https://github.com/metafori-studio/collection-toolbox-backend/issues/171)) ([a375ea0](https://github.com/metafori-studio/collection-toolbox-backend/commit/a375ea0d662498e808d4a4384294af80751ba5d4))


### Miscellaneous Chores

* move .dockerignore to apps ([4ec3d95](https://github.com/metafori-studio/collection-toolbox-backend/commit/4ec3d95b0b447a042b6c505b9c8c8a7af270bb80))
* move apps to separate namespaces ([579c3bc](https://github.com/metafori-studio/collection-toolbox-backend/commit/579c3bcd2f3e7ee17cd2d88865e1bd64b0da30e6))
* move build recipes to respective apps ([c3b987d](https://github.com/metafori-studio/collection-toolbox-backend/commit/c3b987df7415d98fbd0ffdc318c5888d15828b50))
* prefix namespaces and move tests to autoload-dev ([fe75ee3](https://github.com/metafori-studio/collection-toolbox-backend/commit/fe75ee3c91d242e04abc2435a5f0046938ce6a69))
* remove unknown class from media-library configs ([88d78c3](https://github.com/metafori-studio/collection-toolbox-backend/commit/88d78c3246ddb78a7d0f1e4926e5525265edf7db))
* reorganize apps with monorepo builder ([9b66f60](https://github.com/metafori-studio/collection-toolbox-backend/commit/9b66f603b59455ceb70ca321d707fb14da49aa86))
* update deps ([f18b2cf](https://github.com/metafori-studio/collection-toolbox-backend/commit/f18b2cf688f291d0119dc2255842f9f83b8af7bd))

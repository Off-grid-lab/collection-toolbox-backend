# Changelog

## 1.0.0 (2026-12-09)


### Features

* **art:** add artwork creation_date sorting and sort validation ([cddc51b](https://github.com/metafori-studio/collection-toolbox-backend/commit/cddc51b6334276cde422359b9f502584ba2a9a66))
* **art:** add artwork CSV import ([4721a4c](https://github.com/metafori-studio/collection-toolbox-backend/commit/4721a4c2f24611346800fb29cd0694a9ad545885))
* **art:** add artwork detail api with JSON:API resources and docs ([7d2ff37](https://github.com/metafori-studio/collection-toolbox-backend/commit/7d2ff37b305916e9402e2a6dc0c308ee2c48d568))
* **art:** add Artwork Filament resource ([d6adc84](https://github.com/metafori-studio/collection-toolbox-backend/commit/d6adc84489b4cfb6ba6e3c3fac9fd0c9fff979cb))
* **art:** add Artwork model, migrations, enums, casts, and factories ([344e773](https://github.com/metafori-studio/collection-toolbox-backend/commit/344e773ac00ff65403c38e32b862644ce019e5d4))
* **art:** add collection artworks API endpoint ([c020eee](https://github.com/metafori-studio/collection-toolbox-backend/commit/c020eee359738723bdec3e1a5dd7607448be2d2f))
* **art:** add collection detail API endpoint ([42feb77](https://github.com/metafori-studio/collection-toolbox-backend/commit/42feb7778d65ac3e15fe8bb6c9bc69e672c3a83a))
* **art:** add collection details, categories, and publishing scopes ([84593f9](https://github.com/metafori-studio/collection-toolbox-backend/commit/84593f9be06916194fe340c2f22a9f8f1aaa3a3f))
* **art:** add Collection Filament resource ([108cd5a](https://github.com/metafori-studio/collection-toolbox-backend/commit/108cd5ac565a97f1bf4231790a065e1558fdba39))
* **art:** add collection index and featured API endpoints ([3c01f82](https://github.com/metafori-studio/collection-toolbox-backend/commit/3c01f8252eae939181bf8c34e4717614d6ccc2eb))
* **art:** add media-library configuration file ([7f1ef0e](https://github.com/metafori-studio/collection-toolbox-backend/commit/7f1ef0e4d968c5b7e9f8b41928385a0b6bd68984))
* **art:** add translatable measurement_note and support measurement header alias ([2ae817b](https://github.com/metafori-studio/collection-toolbox-backend/commit/2ae817b7f3f1ca079d0c104c90bfd44dc63d5e26))
* **art:** artwork aggregations api ([6bacc91](https://github.com/metafori-studio/collection-toolbox-backend/commit/6bacc91a24b2be99075c2c53938caa54e973844a))
* **art:** artwork index api ([cf49142](https://github.com/metafori-studio/collection-toolbox-backend/commit/cf49142eac9b207c2877c5c4a8ddfeff8446fb11))
* **art:** artwork search api ([ef36e10](https://github.com/metafori-studio/collection-toolbox-backend/commit/ef36e104dfc673a1a63fd19e5fe7a860850f166c))
* **art:** artwork search index ([8dfa3a2](https://github.com/metafori-studio/collection-toolbox-backend/commit/8dfa3a23dbe3f30be59b1002c56a2158f07edacb))
* **art:** install filament ([db27e69](https://github.com/metafori-studio/collection-toolbox-backend/commit/db27e69507ae6d795dd7cf9186058105b54f8994))
* **art:** update default application locales to Czech with English fallback ([022c86e](https://github.com/metafori-studio/collection-toolbox-backend/commit/022c86e92327f2f57aa70dcf67b6058511b7a20d))
* **core:** implement per-user preferred locale selection with middleware and localized notifications ([755cadb](https://github.com/metafori-studio/collection-toolbox-backend/commit/755cadb25f15eec8348fd80fb1c751e4ea21d793))


### Bug Fixes

* **art:** add S3 flysystem package and use configured default filesystem disk for imports ([d9dc467](https://github.com/metafori-studio/collection-toolbox-backend/commit/d9dc467aa63bc271db00aaeb0f491551ecf21965))
* **art:** add S3 flysystem package and use configured default filesystem disk for imports ([aaf0656](https://github.com/metafori-studio/collection-toolbox-backend/commit/aaf065625272e138f2857d4d77d707511d5cbcfd))
* **art:** address artwork search review feedback ([d4d7871](https://github.com/metafori-studio/collection-toolbox-backend/commit/d4d78715985b65cf86f106fa1cbdba305b4900f1))
* **art:** address Filament resource PR review comments ([538ed29](https://github.com/metafori-studio/collection-toolbox-backend/commit/538ed29f692d69dc0b9524615b0480025b4bbd23))
* **art:** address follow-up Kodus review comments ([6044c8f](https://github.com/metafori-studio/collection-toolbox-backend/commit/6044c8f0cbae1c31bce6dc7cfe87669f3c2369a3))
* **art:** address Kodus review comments on artwork CSV import ([ca02a30](https://github.com/metafori-studio/collection-toolbox-backend/commit/ca02a30cfb4d349897dc2a036dd7318c8ade33f7))
* **art:** correct artwork API labels ([7ab0a89](https://github.com/metafori-studio/collection-toolbox-backend/commit/7ab0a899dc9dc4299994e8f770e3ac1acaec6f20))
* **art:** correct artwork API labels ([dad60fc](https://github.com/metafori-studio/collection-toolbox-backend/commit/dad60fc0bf7eec625036a22cbcff1c43c4b56f9a))
* **art:** fail validation when storing uploaded CSV returns false ([223254d](https://github.com/metafori-studio/collection-toolbox-backend/commit/223254d10dd6f07c207b2231ab481e81a7026456))
* **art:** preserve unicode and prime marks in Lidice artwork slugs ([2483662](https://github.com/metafori-studio/collection-toolbox-backend/commit/2483662a45007f22f155c83eee9ca0d08199a833))
* **art:** prevent file path tampering, pre-check ownership, and listen to database-long in dev ([6e186e4](https://github.com/metafori-studio/collection-toolbox-backend/commit/6e186e4e8fae2923424073b2c6d17da8f3fe60d7))
* **art:** reject conflicting CSV header alias and drop measurement_note maxLength ([dd4d5d2](https://github.com/metafori-studio/collection-toolbox-backend/commit/dd4d5d20f4044f5c5ffe2ed3a7d0c5faddc82834))
* bump frankenphp to 1.13.2 ([0fd078a](https://github.com/metafori-studio/collection-toolbox-backend/commit/0fd078afc6fb4336f762b0a9a0ee212a5a2d6eb9))
* bump frankenphp to 1.13.2 ([1c0d484](https://github.com/metafori-studio/collection-toolbox-backend/commit/1c0d48460ca314d90c42af0e2bc984b6797b9904))


### Miscellaneous Chores

* **art:** bind DatabaseSeeder service ([9e1b4e3](https://github.com/metafori-studio/collection-toolbox-backend/commit/9e1b4e3f54620fcd5fdb307299a6d15214a97d84))
* **art:** cleanup default installation ([a883cd4](https://github.com/metafori-studio/collection-toolbox-backend/commit/a883cd4e914e38c129f4ac529e654045ed5f9bc0))
* **art:** init app ([5e593ee](https://github.com/metafori-studio/collection-toolbox-backend/commit/5e593eedaf7947f919bef5b5110b8564e8266933))
* **art:** remove node.js dependencies ([fa692ac](https://github.com/metafori-studio/collection-toolbox-backend/commit/fa692aca5347d3cba79f115352c251dcdc25905f))
* **art:** update database env vars in example ([cfb9388](https://github.com/metafori-studio/collection-toolbox-backend/commit/cfb938837ecc2ac1ffe91b879bf61ad5ea854c88))
* remove dependency on node.js ([bc68743](https://github.com/metafori-studio/collection-toolbox-backend/commit/bc68743dea930713fab2ae7f9bca635254ce7d0a))
* update deps ([f18b2cf](https://github.com/metafori-studio/collection-toolbox-backend/commit/f18b2cf688f291d0119dc2255842f9f83b8af7bd))
* update frankenphp images to 1.13.6 ([c39d46a](https://github.com/metafori-studio/collection-toolbox-backend/commit/c39d46a53bb2f9dc1c4b48ac746a91d03cba49fb))
* update spatie/laravel-medialibrary ([e098300](https://github.com/metafori-studio/collection-toolbox-backend/commit/e098300fab1a511c726c1296d89379f520933c72))

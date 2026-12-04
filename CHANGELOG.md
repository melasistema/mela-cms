# Changelog

## [0.16.0](https://github.com/melasistema/mela-cms/compare/v0.15.0...v0.16.0) (2026-12-04)


### Features

* add mela:check, the problems of a site with the recipe that fixes each ([#67](https://github.com/melasistema/mela-cms/issues/67)) ([2373c07](https://github.com/melasistema/mela-cms/commit/2373c07a9bad029fe7c7b1d3d40d2d47cfc8f236))
* add mela:inspect, the facts of a site for a coding agent ([#64](https://github.com/melasistema/mela-cms/issues/64)) ([1e1c0e8](https://github.com/melasistema/mela-cms/commit/1e1c0e894fd6dc927183c97ff987a2b084aec972))
* add page assertions for site tests ([#68](https://github.com/melasistema/mela-cms/issues/68)) ([f594e59](https://github.com/melasistema/mela-cms/commit/f594e5915e6dfc52980c005734618dcdaedc3fc5))
* name the build loop in the agent guidelines ([#69](https://github.com/melasistema/mela-cms/issues/69)) ([54d062d](https://github.com/melasistema/mela-cms/commit/54d062db06503a044b6aa0a5b031c49e70cf1e12))

## [0.15.0](https://github.com/melasistema/mela-cms/compare/v0.14.0...v0.15.0) (2026-12-01)


### Features

* let a user reset a forgotten password ([483ac3f](https://github.com/melasistema/mela-cms/commit/483ac3ffb99e9264936c96f4daf4a5895e3749db))
* let an admin choose the timezone of the site ([e442921](https://github.com/melasistema/mela-cms/commit/e442921ab8864b6c83c86bf3bd620e7282f32cb5))


### Bug Fixes

* read the core version without decoding installed.json ([84ed624](https://github.com/melasistema/mela-cms/commit/84ed6247fea006e3f929d3b16b6a46a1048eb448))
* warn at install and update when PHP cannot make the image sizes ([aea6ce0](https://github.com/melasistema/mela-cms/commit/aea6ce08ed31dfafcee1d56a567d0c3dab53cca8))

## [0.14.0](https://github.com/melasistema/mela-cms/compare/v0.13.1...v0.14.0) (2026-11-30)


### Features

* fall back to the next site language that has a text ([750b9d2](https://github.com/melasistema/mela-cms/commit/750b9d22bd0f86a541f08fed892d57085b3d5cf3))
* print the images of a rich text in their sizes ([1f1cf84](https://github.com/melasistema/mela-cms/commit/1f1cf8468f3dd8beea148574b9aedc574a205161))
* show the texts of the core in the admin language ([6137048](https://github.com/melasistema/mela-cms/commit/613704855ca7d4ff3bd7287799bafc332777172d))


### Bug Fixes

* announce a record only in the languages it is written in ([d4cc262](https://github.com/melasistema/mela-cms/commit/d4cc262516868de6ce73687fb4eee4efa5264e3e))
* fall back to another language when a rich text is empty ([e8de548](https://github.com/melasistema/mela-cms/commit/e8de548574499f4ce527ad19687fc25414a90778))
* keep a key removed from a key-value setting removed ([eea658c](https://github.com/melasistema/mela-cms/commit/eea658cc7041c88e400c784eeaed37fdf70a8e6b))
* keep the page of a list in its canonical address ([0130dc3](https://github.com/melasistema/mela-cms/commit/0130dc343c2d0fa512167f91baad1e13eddcd7dd))

## [0.13.1](https://github.com/melasistema/mela-cms/compare/v0.13.0...v0.13.1) (2026-11-29)


### Bug Fixes

* keep image sizes that cannot be made again ([3f436d4](https://github.com/melasistema/mela-cms/commit/3f436d4dc6d6217ab7ec4e6ad06b5d3be535c6a0))
* refuse two records at one address ([11dfea4](https://github.com/melasistema/mela-cms/commit/11dfea4eb17dde49650fa66e05053a538701f11d))

## [0.13.0](https://github.com/melasistema/mela-cms/compare/v0.12.4...v0.13.0) (2026-11-29)


### ⚠ BREAKING CHANGES

* a site that takes the new release.yml goes live on every push to master with a feat or fix. The release PR no longer waits for a merge by hand.

### Features

* finish a core update with the commands to run ([#42](https://github.com/melasistema/mela-cms/issues/42)) ([6a7337e](https://github.com/melasistema/mela-cms/commit/6a7337ea0d64ce91c5c59bd509d81df9f905c779))
* release and deploy a site with one merge ([#41](https://github.com/melasistema/mela-cms/issues/41)) ([b869998](https://github.com/melasistema/mela-cms/commit/b869998a863e9549d5218320b5376d86d63f7a3d))


### Bug Fixes

* prepare a deploy before touching the live site ([#43](https://github.com/melasistema/mela-cms/issues/43)) ([7922fd9](https://github.com/melasistema/mela-cms/commit/7922fd9049eb7ff5fccbd2e12e1730731c09864c))
* test and lint a site in one job ([#39](https://github.com/melasistema/mela-cms/issues/39)) ([3707c7c](https://github.com/melasistema/mela-cms/commit/3707c7c9bbe0f28d26d33439dc8db704052fa297))

## [0.12.4](https://github.com/melasistema/mela-cms/compare/v0.12.3...v0.12.4) (2026-11-29)


### Bug Fixes

* refuse to delete the current home page ([#36](https://github.com/melasistema/mela-cms/issues/36)) ([3d7afb8](https://github.com/melasistema/mela-cms/commit/3d7afb8724e9716b7d12072286e5eff58ea89105))

## [0.12.3](https://github.com/melasistema/mela-cms/compare/v0.12.2...v0.12.3) (2026-11-29)


### Bug Fixes

* let a form be saved after a file or page it points to was deleted ([#34](https://github.com/melasistema/mela-cms/issues/34)) ([4bc1a50](https://github.com/melasistema/mela-cms/commit/4bc1a5024f0f52930a9d4d051637e36ccf429927))

## [0.12.2](https://github.com/melasistema/mela-cms/compare/v0.12.1...v0.12.2) (2026-11-29)


### Bug Fixes

* keep what the form does not show when a record is saved ([2a35fd9](https://github.com/melasistema/mela-cms/commit/2a35fd994452c79675eb30be980a305e64933f63))

## [0.12.1](https://github.com/melasistema/mela-cms/compare/v0.12.0...v0.12.1) (2026-10-17)


### Bug Fixes

* answer the root placeholder with a 200 so the stock Laravel test passes. ([9a163a9](https://github.com/melasistema/mela-cms/commit/9a163a97196ef0de4fded186c3f9037ad52fbe50))

## [0.12.0](https://github.com/melasistema/mela-cms/compare/v0.11.0...v0.12.0) (2026-10-16)


### Features

* show a placeholder at the root until a home page is chosen ([ab74ddb](https://github.com/melasistema/mela-cms/commit/ab74ddb6d8363f7b74d848971e956de023c9c149))

## [0.11.0](https://github.com/melasistema/mela-cms/compare/v0.10.0...v0.11.0) (2026-10-16)


### Features

* warn on the Settings page when a site route takes the home page address ([55f0686](https://github.com/melasistema/mela-cms/commit/55f068645bcc08b6f28360423a071becca1957da))

## [0.10.0](https://github.com/melasistema/mela-cms/compare/v0.9.1...v0.10.0) (2026-10-16)


### Features

* remove the stock welcome route on install, so the home page chosen in the panel is served ([#28](https://github.com/melasistema/mela-cms/issues/28)) ([e46e0ee](https://github.com/melasistema/mela-cms/commit/e46e0ee267e29365a7ca7b509f4912bc47d421c9))

## [0.9.1](https://github.com/melasistema/mela-cms/compare/v0.9.0...v0.9.1) (2026-10-16)


### Bug Fixes

* install the core from Packagist without a GitHub token ([123bd74](https://github.com/melasistema/mela-cms/commit/123bd741a9f4c242a7a55b4a8398329dbc266439))

## [0.9.0](https://github.com/melasistema/mela-cms/compare/v0.8.1...v0.9.0) (2026-10-16)


### Features

* brand the admin panel with the MelaCMS colours, favicon, login logo and footer ([5eb0f67](https://github.com/melasistema/mela-cms/commit/5eb0f67be4e6bb2c78d30562203b8f044021c8ff))

## [0.8.1](https://github.com/melasistema/mela-cms/compare/v0.8.0...v0.8.1) (2026-10-16)


### Bug Fixes

* let Dependabot read the private core without editing its config ([31ea2aa](https://github.com/melasistema/mela-cms/commit/31ea2aa46209da90bf5981f974e081723cd0dfa7))

## [0.8.0](https://github.com/melasistema/mela-cms/compare/v0.7.0...v0.8.0) (2026-10-16)


### Features

* show the MelaCMS version and what's new on the Settings page ([e20e8c8](https://github.com/melasistema/mela-cms/commit/e20e8c8188be46bbd00e1250160799901445ef1b))

## [0.7.0](https://github.com/melasistema/mela-cms/compare/v0.6.0...v0.7.0) (2026-10-16)


### Features

* ask about a template only when the core changed it ([164ecf3](https://github.com/melasistema/mela-cms/commit/164ecf3e22a06f1afb8451d1cacbe0155229045d))


### Bug Fixes

* run Composer on the PHP that runs artisan in mela:update ([c975485](https://github.com/melasistema/mela-cms/commit/c9754851409caa6d93898d325872c10d2e853245))

## [0.6.0](https://github.com/melasistema/mela-cms/compare/v0.5.3...v0.6.0) (2026-10-16)


### Features

* update the core with one command in mela:update ([ea09262](https://github.com/melasistema/mela-cms/commit/ea09262c84a49e230d9707cf02d36e4148d79904))

## [0.5.3](https://github.com/melasistema/mela-cms/compare/v0.5.2...v0.5.3) (2026-10-15)


### Bug Fixes

* print the full locale in og:locale and query the SEO cover image once ([f002700](https://github.com/melasistema/mela-cms/commit/f002700cbe2cab81c48d37b3fa2b89d589d1823e))

## [0.5.2](https://github.com/melasistema/mela-cms/compare/v0.5.1...v0.5.2) (2026-10-15)


### Bug Fixes

* qualify the publication date column in the published scope ([27b086e](https://github.com/melasistema/mela-cms/commit/27b086e1de8bd92338c2391f72ecd6067ab52e2e))

## [0.5.1](https://github.com/melasistema/mela-cms/compare/v0.5.0...v0.5.1) (2026-10-14)


### Bug Fixes

* skip the sizes of an image that does not fit in the memory limit ([b5147ae](https://github.com/melasistema/mela-cms/commit/b5147ae777dd55eef9c12f6a32fe3fb16e69e2e1))

## [0.5.0](https://github.com/melasistema/mela-cms/compare/v0.4.5...v0.5.0) (2026-10-14)


### Features

* let a site configure the admin panel ([7db2750](https://github.com/melasistema/mela-cms/commit/7db27509a24a7cd09d3331655f61a6cdb371921a))

## [0.4.5](https://github.com/melasistema/mela-cms/compare/v0.4.4...v0.4.5) (2026-10-14)


### Bug Fixes

* date the migration of the entity guide after the core tables ([#14](https://github.com/melasistema/mela-cms/issues/14)) ([52bbaaf](https://github.com/melasistema/mela-cms/commit/52bbaaf72d0830d9e99eae0b03df766363e4ad10))

## [0.4.4](https://github.com/melasistema/mela-cms/compare/v0.4.3...v0.4.4) (2026-10-14)


### Bug Fixes

* find a page in the admin search whatever the case of its letters ([#12](https://github.com/melasistema/mela-cms/issues/12)) ([8eecdd0](https://github.com/melasistema/mela-cms/commit/8eecdd09bfc98c65e86ff64935621ba2793b2ac2))

## [0.4.3](https://github.com/melasistema/mela-cms/compare/v0.4.2...v0.4.3) (2026-10-13)


### Bug Fixes

* keep the address of a page when the default language changes ([b8c332c](https://github.com/melasistema/mela-cms/commit/b8c332c5bcf3c3f5923c92c34133d1ba1443dbfb))

## [0.4.2](https://github.com/melasistema/mela-cms/compare/v0.4.1...v0.4.2) (2026-10-13)


### Bug Fixes

* refuse a page address that a route of the site already answers ([4eda948](https://github.com/melasistema/mela-cms/commit/4eda948a118a5c30c8ce6c63bfb07b0c5456eb2c))

## [0.4.1](https://github.com/melasistema/mela-cms/compare/v0.4.0...v0.4.1) (2026-10-13)


### Bug Fixes

* create the core roles after every migration run ([fd1a4d0](https://github.com/melasistema/mela-cms/commit/fd1a4d0a1e0ce3ad3fc1ad4bd8724ee4f6ebc14d))

## [0.4.0](https://github.com/melasistema/mela-cms/compare/v0.3.1...v0.4.0) (2026-10-12)


### Features

* add mela:update --check and run it in the site's CI ([174d3f0](https://github.com/melasistema/mela-cms/commit/174d3f04f4bdf94017465c955c64181be1b8730f))

## [0.3.1](https://github.com/melasistema/mela-cms/compare/v0.3.0...v0.3.1) (2026-10-12)


### Bug Fixes

* stop the deploy with a message naming PHP_BIN when the server's PHP is below 8.4 ([6580805](https://github.com/melasistema/mela-cms/commit/65808050767598dc4a38286f7b4f6ecc3e769e60))

## [0.3.0](https://github.com/melasistema/mela-cms/compare/v0.2.2...v0.3.0) (2026-10-12)


### Features

* add mela:super-admin to create the first account on a deployed site ([d29d8de](https://github.com/melasistema/mela-cms/commit/d29d8def93bb9d4c5e22e2790901e765efe10826))

## [0.2.2](https://github.com/melasistema/mela-cms/compare/v0.2.1...v0.2.2) (2026-10-12)


### Bug Fixes

* remove the caches of the previous release before the deploy runs artisan ([a48148a](https://github.com/melasistema/mela-cms/commit/a48148a3b5c383c3b3b90f4339b83523a5f5c307))

## [0.2.1](https://github.com/melasistema/mela-cms/compare/v0.2.0...v0.2.1) (2026-10-12)


### Bug Fixes

* give missing config keys their defaults when the config is cached ([0d44552](https://github.com/melasistema/mela-cms/commit/0d445523e9f344857f6adb39e3702e9d6517a66d))

## [0.2.0](https://github.com/melasistema/mela-cms/compare/v0.1.0...v0.2.0) (2026-10-11)


### Features

* add languages, localized URLs and translatable content ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))
* add pages and the building blocks for site content ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))
* add SEO tags and the sitemap ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))
* add the entity guide for coding agents ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))
* add the media library ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))
* add the site settings page ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))
* add the users screen and the profile page ([#2](https://github.com/melasistema/mela-cms/issues/2)) ([ef7a1c6](https://github.com/melasistema/mela-cms/commit/ef7a1c6e7493b4ce2709baf1ea5d1d0da868106e))

## 0.1.0 (2026-10-10)


### Features

* add mela:install and mela:update commands ([f51972a](https://github.com/melasistema/mela-cms/commit/f51972ada8adb9167b260856e0239baf1ae26cc6))


### Bug Fixes

* target the pushed branch in release-please workflows ([c08a97d](https://github.com/melasistema/mela-cms/commit/c08a97ddefeafb04282b1ad59d972bbd3db4e127))

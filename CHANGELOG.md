## [13.18.0](https://github.com/yajra/laravel-oci8/compare/v13.17.1...v13.18.0) (2026-12-22)

### Features

* add 'places' key to column definition array ([#1061](https://github.com/yajra/laravel-oci8/issues/1061)) ([9b01995](https://github.com/yajra/laravel-oci8/commit/9b01995d0301f2c0a5b80cb58b9f9874261ebf3e))
* support bitwise operators in Oracle queries ([#1042](https://github.com/yajra/laravel-oci8/issues/1042)) ([ff0b5fc](https://github.com/yajra/laravel-oci8/commit/ff0b5fc23f5d276ea353a36b35623ad5503c8229))

### Bug Fixes

* reject null XOR masks in nested Oracle joins ([9b8c8a2](https://github.com/yajra/laravel-oci8/commit/9b8c8a2192d5e8deb205b6509fd18c00cb10a7ae))

## [13.17.1](https://github.com/yajra/laravel-oci8/compare/v13.17.0...v13.17.1) (2026-12-18)

### Bug Fixes

* preserve nulls in batch BLOB inserts and upserts ([264dbfb](https://github.com/yajra/laravel-oci8/commit/264dbfb3e74762c83c745260689af4acea094872))

## [13.17.0](https://github.com/yajra/laravel-oci8/compare/v13.16.1...v13.17.0) (2026-12-18)

### Features

* automatic blob handling ([5d4717b](https://github.com/yajra/laravel-oci8/commit/5d4717bc8c94a90c9e47ff5278dd3dddf815696a))

### Bug Fixes

* pint :robot: ([2175c0d](https://github.com/yajra/laravel-oci8/commit/2175c0d78586fd434b550241495a609aa68ff42c))
* qualify the Oracle spatial metadata view during registration ([69788f7](https://github.com/yajra/laravel-oci8/commit/69788f7b828dc23abba2bd8e4c1f1ccd0200e633))

## [13.16.1](https://github.com/yajra/laravel-oci8/compare/v13.16.0...v13.16.1) (2026-12-17)

### Bug Fixes

* clean up spatial metadata after dropping tables and columns ([033cbd6](https://github.com/yajra/laravel-oci8/commit/033cbd6b0cb4aba11f04101544e376ceeaab7ba1)), closes [#1058](https://github.com/yajra/laravel-oci8/issues/1058)
* clean up spatial metadata after dropping tables and columns ([#1060](https://github.com/yajra/laravel-oci8/issues/1060)) ([98f0c52](https://github.com/yajra/laravel-oci8/commit/98f0c52a4745cab33864a1f59cdd9cd5e677455a)), closes [#1058](https://github.com/yajra/laravel-oci8/issues/1058)

## [13.16.0](https://github.com/yajra/laravel-oci8/compare/v13.15.3...v13.16.0) (2026-12-12)

### Features

* support spatial and vector columns and queries ([924f059](https://github.com/yajra/laravel-oci8/commit/924f059512a369e6c7d62e30b733c8ebe407b0a0))
* support spatial and vector columns and queries ([#1054](https://github.com/yajra/laravel-oci8/issues/1054)) ([3fac848](https://github.com/yajra/laravel-oci8/commit/3fac84881ef52f54ea8f1e97b793d6476c801cdc))

### Bug Fixes

* keep existing spatial metadata when the index comes in a later migration ([fe9c9a0](https://github.com/yajra/laravel-oci8/commit/fe9c9a09607848cf0223366c1d2d412eab1c55e8))
* refuse a spatial index on a table of another schema ([19ec53e](https://github.com/yajra/laravel-oci8/commit/19ec53e8865e33dcd2fd0a2ec540d0e8a394b350))
* register spatial metadata with the column and drop vector indexes ([7058174](https://github.com/yajra/laravel-oci8/commit/7058174796ecc0f44eb4ef32976100747194ca1f))
* resolve spatial metadata ownership from the Oracle write session ([0c7154c](https://github.com/yajra/laravel-oci8/commit/0c7154c897d1312010e61423b18ff8358665e7c0))
* resolve spatial metadata ownership from the Oracle write session ([#1057](https://github.com/yajra/laravel-oci8/issues/1057)) ([5f0dd1c](https://github.com/yajra/laravel-oci8/commit/5f0dd1c20831259b233b53ec446578a2cb6cf980))
* resolve the spatial owner from the session schema ([4bc88d0](https://github.com/yajra/laravel-oci8/commit/4bc88d0c834b60efafb9e338c98d680b98617d0e))

### Tests

* read the spatial point through its attributes ([48aef84](https://github.com/yajra/laravel-oci8/commit/48aef84d3d73be3d56082b81827b6f781f214701))

### Documentation

* list spatial and vector support in the compatibility tables ([a700144](https://github.com/yajra/laravel-oci8/commit/a70014491bf3eca76eb131fde5f3fc71947414cf))

## [13.15.3](https://github.com/yajra/laravel-oci8/compare/v13.15.2...v13.15.3) (2026-12-10)

### Bug Fixes

* drop only the Oracle Text preferences that exist ([a5163eb](https://github.com/yajra/laravel-oci8/commit/a5163eb6eabdf547c270a139adb6fca32c3a01d1))
* keep Oracle Text preference names within 30 characters ([9925327](https://github.com/yajra/laravel-oci8/commit/9925327340be7e147f61d1218011af097cc86818))
* look up Oracle Text indexes and preferences on the write connection ([69de382](https://github.com/yajra/laravel-oci8/commit/69de3822c41a98fd95bc28b5c7ad15870f8643cb))

### Tests

* keep the full-text index names within the 11g limit ([e5d8acc](https://github.com/yajra/laravel-oci8/commit/e5d8accfa1b2208b717055ee0942d8b18a8195b8))

## [13.15.2](https://github.com/yajra/laravel-oci8/compare/v13.15.1...v13.15.2) (2026-12-03)

### Bug Fixes

* compile restrict and no action on delete as Oracle's default ([d1f4b06](https://github.com/yajra/laravel-oci8/commit/d1f4b06622319655a71f84d7de0302b2a9f1f697))

### Documentation

* describe how foreign-key delete actions compile ([40fe747](https://github.com/yajra/laravel-oci8/commit/40fe747a5fdbf8904180fd95e73ccf0f60651940))

## [13.15.1](https://github.com/yajra/laravel-oci8/compare/v13.15.0...v13.15.1) (2026-11-27)

### Performance Improvements

* bind table and schema in column introspection ([0b99bf8](https://github.com/yajra/laravel-oci8/commit/0b99bf8788649d15e6695b8b5ad22fd3a5ef0560))

## [13.15.0](https://github.com/yajra/laravel-oci8/compare/v13.14.1...v13.15.0) (2026-11-24)

### Features

* **ci:** add php 8.6 to ci ([3272736](https://github.com/yajra/laravel-oci8/commit/3272736a26864a91f54723f37db6cb2e2993d68d))

### Bug Fixes

* detect primary indexes across Oracle schemas ([e21720c](https://github.com/yajra/laravel-oci8/commit/e21720cbb1fb40f3a28905e91b7af11ee6de5fe1))
* preserve index expressions without XML aggregation ([386a3c8](https://github.com/yajra/laravel-oci8/commit/386a3c86307abcbe018da469e71d1858bfa46314))
* read own primary constraints reliably on Oracle 11g ([c771576](https://github.com/yajra/laravel-oci8/commit/c771576e193b8b9eba16cc177fbc899d16fdbd6b))

### Documentation

* remove unrelated README change ([c3283e3](https://github.com/yajra/laravel-oci8/commit/c3283e3f1c43c5a3beda9cdccb5ba3a4b7add860))

## [13.14.1](https://github.com/yajra/laravel-oci8/compare/v13.14.0...v13.14.1) (2026-11-13)

### Bug Fixes

* run insertGetId through Laravel query lifecycle (Laravel 13) ([9270193](https://github.com/yajra/laravel-oci8/commit/9270193cfe6de38d90d5d44b787aa40bfc641c89))

## [13.14.0](https://github.com/yajra/laravel-oci8/compare/v13.13.0...v13.14.0) (2026-09-15)

### Features

* support multi-column distinct counts ([6bfe82a](https://github.com/yajra/laravel-oci8/commit/6bfe82a0429d6c6a8095aeae6c633bb872d8ff50))

### Bug Fixes

* compile nested JSON length paths ([a50281e](https://github.com/yajra/laravel-oci8/commit/a50281e7fbe7db577069648b1f793d85468b3458))

### Documentation

* document schema and query builder compatibility ([aae4ddd](https://github.com/yajra/laravel-oci8/commit/aae4dddb2a44c1923765ed3fb91993e787503261))

## [13.13.0](https://github.com/yajra/laravel-oci8/compare/v13.12.0...v13.13.0) (2026-09-12)

### Features

* add Oracle schema auto-increment starting value support ([7ac3e32](https://github.com/yajra/laravel-oci8/commit/7ac3e32195bef91bb869cdf6c80b7e2495fcdd4a))
* add Oracle schema virtualAs column support ([a0e0ae9](https://github.com/yajra/laravel-oci8/commit/a0e0ae9d7cc9c911718b75446d8d60f03b56031d))
* compile Oracle timestamp precision ([d633661](https://github.com/yajra/laravel-oci8/commit/d633661395b91262416807e48bfe08e17ac89ef2))
* constrain CLOB-backed JSON columns ([7f331d3](https://github.com/yajra/laravel-oci8/commit/7f331d336fb1cb927d5462b00df7eed4c0784a26))
* expose Oracle current schema listing ([f68b1d0](https://github.com/yajra/laravel-oci8/commit/f68b1d0572cbce57f39b20bcd5561a2fc6de7610))
* for compileDropDatabaseIfExists and compileCreateDatabase throw unsupported exceptions ([69d86be](https://github.com/yajra/laravel-oci8/commit/69d86bee44412223ba036b44dcc5b80b9c48bdbe))
* implement compileSchemas to get schemas ([baa799c](https://github.com/yajra/laravel-oci8/commit/baa799c013c751a8fd21148892943c86dd3f793b))
* support collated Oracle columns ([aa08d72](https://github.com/yajra/laravel-oci8/commit/aa08d725103cdb6fb889c251064a9ce96cf60961))
* support dropping Oracle spatial indexes ([b1c3575](https://github.com/yajra/laravel-oci8/commit/b1c3575bb330d9d33579d99c29427f941ed35c87))
* support invisible Oracle columns ([e3d0e21](https://github.com/yajra/laravel-oci8/commit/e3d0e216199934626606ca5ed7f17ee2a767da57))
* support online Oracle unique indexes ([2525305](https://github.com/yajra/laravel-oci8/commit/252530590e572f9967d90b473b38ab44582236c9))
* support Oracle real columns ([e959139](https://github.com/yajra/laravel-oci8/commit/e9591394cb5e698cc956efa7e99aa75a84783dcd))
* support Oracle tinyText columns ([6aa29e2](https://github.com/yajra/laravel-oci8/commit/6aa29e20c0018444873b635c74c459d635ad3bf0))
* support Oracle useCurrent columns ([d72c134](https://github.com/yajra/laravel-oci8/commit/d72c1341ee0f87b7b799d665f6a67998c51a06cb))
* support Oracle year columns ([810e01e](https://github.com/yajra/laravel-oci8/commit/810e01ec0398686fa7c02fc01087651cbc534d47))

### Bug Fixes

* disable Oracle schema transactions ([7d21112](https://github.com/yajra/laravel-oci8/commit/7d21112698ef897a729d50b2d9a2f54ff34feaac))
* escape Oracle enum literals ([9e88e53](https://github.com/yajra/laravel-oci8/commit/9e88e53eb4637555d40af345d075d2e8d9f29f1e))
* honor explicit not-null column changes ([5af1b96](https://github.com/yajra/laravel-oci8/commit/5af1b9693683f2c2dd1ea8d9a93e2ac15fb20d96))
* introspect Oracle foreign keys correctly ([5c10995](https://github.com/yajra/laravel-oci8/commit/5c1099555aef376a0fad713e3f9242144c4cdd81))
* preserve Oracle drop table errors ([2fcbdbb](https://github.com/yajra/laravel-oci8/commit/2fcbdbbf33ea2b44df8be0af5af93204f77000aa))
* quote Oracle foreign key toggles ([0580f9b](https://github.com/yajra/laravel-oci8/commit/0580f9bffbae4edb8b7b88f56d6ad1636e938914))
* remove explicit null Oracle comments ([15e4659](https://github.com/yajra/laravel-oci8/commit/15e4659447637371000ac06618bc687c6fc31312))
* remove explicit null Oracle defaults ([9289eae](https://github.com/yajra/laravel-oci8/commit/9289eae44ab699e7f2694fba214653fb920054f6))
* wrap Oracle full-text columns ([057017f](https://github.com/yajra/laravel-oci8/commit/057017fd866cdc987a6d856c71ecc3f9143cbf93))
* wrap Oracle schema identifiers ([1ef4fab](https://github.com/yajra/laravel-oci8/commit/1ef4fabf1cebd1e37d84794b75457f52f916d9b1))

## [13.12.0](https://github.com/yajra/laravel-oci8/compare/v13.11.2...v13.12.0) (2026-09-09)

### Features

* add tests for limit and offset with quoted aliases in OracleGrammar ([b692a47](https://github.com/yajra/laravel-oci8/commit/b692a47d4e8912aedad290bbd1d7d4ba28ecff60))

### Bug Fixes

* remove unnecessary wrapping of column alias in OracleGrammar ([60671f5](https://github.com/yajra/laravel-oci8/commit/60671f54865899cb6957d844f6bc4e570f35e04b))

## [13.11.2](https://github.com/yajra/laravel-oci8/compare/v13.11.1...v13.11.2) (2026-09-01)

### Bug Fixes

* compile joined updates for Oracle ([8f6b96c](https://github.com/yajra/laravel-oci8/commit/8f6b96ca908745bea35a601519500b4dacfd05b7))

### Documentation

* restore missing release notes ([c62ea4f](https://github.com/yajra/laravel-oci8/commit/c62ea4f1a4c5edceb8e83b5dfdef97cefb0f6fb2))

## [13.11.1](https://github.com/yajra/laravel-oci8/compare/v13.11.0...v13.11.1) (2026-08-25)

### Bug Fixes

* gate JSON queries by Oracle version ([e7d2ff2](https://github.com/yajra/laravel-oci8/commit/e7d2ff2491b91f44ef0b2917a720ddc68f97fde7))
* wrap table aliases and prefix qualified names ([1632a30](https://github.com/yajra/laravel-oci8/commit/1632a305285f114c2e400a804bb64d59e6edb9d3))

### Tests

* add compatibility tests for whereBetweenSubquery ([a70f69e](https://github.com/yajra/laravel-oci8/commit/a70f69e7783bef496c00e6c8acd90ffbba32a3e6))
* cover incrementEach and decrementEach ([89b97cc](https://github.com/yajra/laravel-oci8/commit/89b97cc54eb1f1a48a1dd90f8cbfc4a4a979a92e))

### Continuous Integration

* semantic release ([a42950a](https://github.com/yajra/laravel-oci8/commit/a42950a21c25e5266645b644843936415144bff6))

## [13.11.0](https://github.com/yajra/laravel-oci8/compare/v13.10.1...v13.11.0) (2026-08-22)

### Bug Fixes

* hint should be added to the outside query only ([06c4db0](https://github.com/yajra/laravel-oci8/commit/06c4db030d2f05e8a8a01e20c94375ba0ec80387))

### Features

* add regex predicate support ([cf36046](https://github.com/yajra/laravel-oci8/commit/cf36046bde8c07594d5ee83f3a9a8e5986cee560))

### Tests

* sync tests from laravel framework ([cc5fa3b](https://github.com/yajra/laravel-oci8/commit/cc5fa3bad2df528135237cd7f16e9dcb324e6ddc))

## [13.10.1](https://github.com/yajra/laravel-oci8/compare/v13.10.0...v13.10.1) (2026-07-21)

### Bug Fixes

* constrain OracleEloquent LOB updates to the model key ([6bdb952](https://github.com/yajra/laravel-oci8/commit/6bdb952b2a1b90685774e1f2a5bccc51468eab6f))

### Tests

* add more tests for OracleEloquent ([f492687](https://github.com/yajra/laravel-oci8/commit/f492687ccc9c605edbdf29cd5ca888fc4527150d))

### Continuous Integration

* add debug switches to phpunit commands for better debugging ([6f8fea0](https://github.com/yajra/laravel-oci8/commit/6f8fea0ddb1d9a677eab88de972a86da3d84ae95))

## [13.10.0](https://github.com/yajra/laravel-oci8/compare/v13.9.0...v13.10.0) (2026-07-17)

### Bug Fixes

* pint :robot: ([8ec401a](https://github.com/yajra/laravel-oci8/commit/8ec401a96b85e988cb2dc3b106bbccd9d99f99d2))

### Features

* add support for cascadeOnTruncate ([c5bed8b](https://github.com/yajra/laravel-oci8/commit/c5bed8b87f55fd10a22b3b9690e0fcf66465e986))
* add support for deferrable and initiallyImmediate on indexes and foreign keys ([dba4a56](https://github.com/yajra/laravel-oci8/commit/dba4a567d4f30d4f5dffa7bb6ed87e491192a5f4))
* add support for notValid in schema builder ([932ca90](https://github.com/yajra/laravel-oci8/commit/932ca90a0d2e3f178e4ec9fdb1b8ec77078f5ba0))
* add support for online mode for indexes ([9956814](https://github.com/yajra/laravel-oci8/commit/9956814a2b3a8245e8c972d940b484d0609d8934))
* add support for temporary tables in schema builder ([90b84c2](https://github.com/yajra/laravel-oci8/commit/90b84c2c5f65d3eb9fc4130db09b71b27d7850a2))

## [13.9.0](https://github.com/yajra/laravel-oci8/compare/v13.8.0...v13.9.0) (2026-07-17)

### Bug Fixes

* include all changes in release notes ([2628ac2](https://github.com/yajra/laravel-oci8/commit/2628ac2b4a461a2d9e1946de441b523678adbe0b))
* install semantic release plugins ([f050630](https://github.com/yajra/laravel-oci8/commit/f050630468a01e51bcfe490407622ed777412e6b))
* pint :robot: ([a500abc](https://github.com/yajra/laravel-oci8/commit/a500abc519c3a771903a7b826faa27cb28225a01))

### Features

* implement update from grammar feature ([dccbc88](https://github.com/yajra/laravel-oci8/commit/dccbc88c47c0b2253cde28e0de887994eb9d9721))

# [13.8.0](https://github.com/yajra/laravel-oci8/compare/v13.7.0...v13.8.0) (2026-07-12)


### Features

* support group limits in Oracle queries ([97c5cc3](https://github.com/yajra/laravel-oci8/commit/97c5cc3c9785b376caf18735496fd4ed7c7872b8))

# [13.7.0](https://github.com/yajra/laravel-oci8/compare/v13.6.0...v13.7.0) (2026-06-15)


### Bug Fixes

* strip qualifiers from Oracle update columns ([c9f0689](https://github.com/yajra/laravel-oci8/commit/c9f0689b2ee0f04fce9a88a136d513c200235810))


### Features

* implement whereNullSafeEquals ([843e8df](https://github.com/yajra/laravel-oci8/commit/843e8dfa3df69c103c58956f7e4920d47296f3b6))
* support wiping Oracle views and types ([4aa5397](https://github.com/yajra/laravel-oci8/commit/4aa5397048f9858ac9207b4443bd238becacf147))

# [13.6.0](https://github.com/yajra/laravel-oci8/compare/v13.5.1...v13.6.0) (2026-06-11)


### Bug Fixes

* union limit/offset ([9160c60](https://github.com/yajra/laravel-oci8/commit/9160c60d2e63f7ad7e9636fc36d0deee0c95fcda))


### Features

* add json update support for 19c and above ([416b731](https://github.com/yajra/laravel-oci8/commit/416b731c5483b141b4c2f7cc76d6055def2ad9a9))

## [13.5.1](https://github.com/yajra/laravel-oci8/compare/v13.5.0...v13.5.1) (2026-05-26)


### Bug Fixes

* whereIntegerNotInRaw not working above 1000, chunking uses "or" instead of "and" ([559ff19](https://github.com/yajra/laravel-oci8/commit/559ff19d1feab12f25e4d6ff03c454ada8f57eaa))

# [13.5.0](https://github.com/yajra/laravel-oci8/compare/v13.4.1...v13.5.0) (2026-05-26)


### Bug Fixes

* pint :robot: ([e1f6b2d](https://github.com/yajra/laravel-oci8/commit/e1f6b2da2a11b2717476aba30fe40ba3d655712b))


### Features

* improve column introspection ([f8d3743](https://github.com/yajra/laravel-oci8/commit/f8d3743a827aa3a4346b3d3a31fc76c77bb66fe8))

## [13.4.1](https://github.com/yajra/laravel-oci8/compare/v13.4.0...v13.4.1) (2026-05-16)


### Bug Fixes

* limit index length to 30 to prevent errors on oracle 11g and below ([25f3cea](https://github.com/yajra/laravel-oci8/commit/25f3ceae05d168b5debb83090d4bc504867c6beb))

# [13.4.0](https://github.com/yajra/laravel-oci8/compare/v13.3.0...v13.4.0) (2026-05-14)


### Features

* add timeout options for Oracle connection configuration ([d76d1bc](https://github.com/yajra/laravel-oci8/commit/d76d1bc3f07b03de18ab6ce96ed7618686abe091))

# [13.3.0](https://github.com/yajra/laravel-oci8/compare/v13.2.1...v13.3.0) (2026-04-27)


### Bug Fixes

* pint :robot: ([f9edd16](https://github.com/yajra/laravel-oci8/commit/f9edd16887f548f69141a0b9d8ff3af9fcb4141b))
* scope badges to master branch ([37b13af](https://github.com/yajra/laravel-oci8/commit/37b13afb73c9174916551c0719dca022684ee8ad))


### Features

* add support for joinLateral ([6b45a47](https://github.com/yajra/laravel-oci8/commit/6b45a47b251a712c32cb2ccd559028989734583b))

## [13.2.1](https://github.com/yajra/laravel-oci8/compare/v13.2.0...v13.2.1) (2026-04-13)


### Bug Fixes

* compileDropAllTables for identity columns ([239001b](https://github.com/yajra/laravel-oci8/commit/239001b2b4d0bc5a7b780aa78e6326d0b89793d7))
* pint :robot: ([abccdf3](https://github.com/yajra/laravel-oci8/commit/abccdf3f7b4ddad62b1ef924e7334b3c5b259c09))

# [13.2.0](https://github.com/yajra/laravel-oci8/compare/v13.1.0...v13.2.0) (2026-04-07)


### Features

* implement compileThreadCount ([9cb4f03](https://github.com/yajra/laravel-oci8/commit/9cb4f0320f83d1a1639dd3d046b5713c9e0c8786))
* use native json type for Oracle 21c and above ([eb039ce](https://github.com/yajra/laravel-oci8/commit/eb039cee9981962f9c969efc12507c6e8232e86f))

# [13.1.0](https://github.com/yajra/laravel-oci8/compare/v13.0.0...v13.1.0) (2026-04-07)


### Bug Fixes

* move binary_ci in whereLike to 12cR2 version ([8f41811](https://github.com/yajra/laravel-oci8/commit/8f41811ae6b6faa12dd6e3f4cef3d32d3110c0db))
* pint :robot: ([09a8d0a](https://github.com/yajra/laravel-oci8/commit/09a8d0a3846909daf58e344d603eca7ddb648230))
* table comment generation in SchemaBuilder ([f0057e1](https://github.com/yajra/laravel-oci8/commit/f0057e108518bffb5d2dd81ca376aaf82e808e99))
* typo in OracleGrammar comment retrieval ([13e6838](https://github.com/yajra/laravel-oci8/commit/13e683854bbd3d7b33a39814ac49ffd3e4763c56))


### Features

* add context7 configuration file ([73560ae](https://github.com/yajra/laravel-oci8/commit/73560ae48ebf7bb5418eb8317febbff039a4f787))
* dependency-aware join reorder ([e609a08](https://github.com/yajra/laravel-oci8/commit/e609a08302ccc467b7b4078d1dd51e6577e749f0))
* implement index renaming in OracleGrammar ([5f5d45d](https://github.com/yajra/laravel-oci8/commit/5f5d45d6a346affbd957bd36379b2fc9581cbcd5))
* update larastan extension ([b6c3d1f](https://github.com/yajra/laravel-oci8/commit/b6c3d1f033972b4738672d560423fa68ccb16932))

## v13.0.0 - 2026-03-18

- Laravel 13 support

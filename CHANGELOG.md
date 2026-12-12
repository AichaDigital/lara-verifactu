# Changelog

All notable changes to `lara-verifactu` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.7.1] - 2026-12-12

### Fixed

- **The PNG QR no longer fails when the process runs under a decimal-comma locale** (AID-2597). ImageMagick formats its drawing coordinates with the C library's `LC_NUMERIC`; under `es_ES.UTF-8`, `de_DE.UTF-8` or any locale with a decimal comma it built invalid MVG and threw `ImagickException: NonconformingDrawingPrimitiveDefinition`, so `createRegistry` failed and the whole registration rolled back (a worker, cron or CLI started from a Spanish shell could not register invoices). The PNG render now runs under `LC_NUMERIC=C` and the caller's value is restored afterwards, also when the render throws. The PNG bytes are identical to those produced under `C`; the SVG path and the public API are unchanged. Consumers no longer need to start PHP with `LC_ALL=C`.

## [1.7.0] - 2026-12-11

### Added

- **Package-wide activation switch `verifactu.enabled`, off by default** (AID-1907). Activating Verifactu is the consumer's responsibility: set `VERIFACTU_ENABLED=true`. The value is parsed strictly (`true`/`false`, `1`/`0`, `on`/`off`, `yes`/`no`); anything else, an empty value included, throws `ConfigurationException` instead of being read as off or on. A configuration file published before 1.7 reads the missing key as off.
- **`Verifactu::enabled()`** answers whether the package will register, so consumers ask the package instead of reading its configuration. **`Verifactu::fake(honourSwitch: true)`** makes the fake follow the switch; the default fake ignores it and `enabled()` returns `true` under it. `amendRejected()` is now intercepted in fake mode.
- **`VerifactuDisabledException`**, with `isSubmissionRefusal()` and `registryId()` to tell a send refused before leaving from any other refusal.

### Changed

- **A consumer that never set `verifactu.enabled` now gets `VerifactuDisabledException` from `register()`, `cancel()`, `amendRejected()` and `sendBatch()`.** Set `VERIFACTU_ENABLED=true` to keep today's behaviour. While disabled, nothing creates a registry, chains, sends or fires an event; `batchRegister()` throws before its loop; `submitToAeat()` leaves the registry untouched; `verifactu:register` exits with failure; `verifactu:retry-failed` sends nothing and exits with success; the three queued jobs end in a logged `verifactu.disabled_noop` and are consumed, not paused. Reads keep working. Pending registries are not resent automatically when the switch turns on (`retry.resend_pending` is the lever). **This ships as a minor version only under the owner's signed exception of 2026-11-08** (`2026-11-08-excepcion-firmada-lara-verifactu-aid-1907`, review due 2026-11-23). See `UPGRADE-1.7.md`.
- **While the package is disabled, resolving the registrar, the facade or a job no longer builds the AEAT client.** The package binds `AeatClientContract` to an internal proxy that builds the client at once when the switch is on, exactly as before, and defers it when off, so an unusable AEAT configuration cannot fail before an activation guard.
- **`AeatClient::sendBatch()` is one admitted effect**: it checks activation once and refuses the whole batch when off; a switch change during an admitted batch no longer turns its remaining items into generic failures.
- **`verifactu:status` and `verifactu:install` warn when the package is disabled** and report an invalid value instead of throwing. `verifactu:install` now reads the environment from `aeat.environment` instead of the undeclared `verifactu.environment`.
- **Security: `robrichards/xmlseclibs` moves from `^3.1` to `^5.0`** (AID-1692). Every 3.x release is covered by seven advisories (PKSA-z2rb-kv94-fmmm critical; PKSA-6tmd-gxtt-h199 and PKSA-b8d5-f8d4-sfzq high; three medium, one low) and no fixed 3.x exists, so `composer audit` fails in any consumer of 1.6.0. 5.0 is chosen over 4.0.x because upstream marks 4.0.x as receiving no further releases. **New transitive runtime requirement: `phpseclib/phpseclib` `^3.0.58`**, pulled in by xmlseclibs 5. The package's own PHP (`^8.3`) and extensions (`ext-openssl`, `ext-dom`, `ext-libxml`) already meet xmlseclibs 5. The package only signs (`CertificateManager::sign()`, opt-in through `verifactu.signing.enabled`); the signatures it produces are byte-identical to 3.1.5's for the same key and input (verified on the AEAT example record and on real alta and anulación records built by the package). A consumer that calls xmlseclibs directly to verify or decrypt must read the xmlseclibs 4.0 and 5.0 breaking changes: they tighten verification and decryption defaults, not signing.

### Fixed

- **`verifactu:status` no longer crashes when no certificate path is configured.** It passed `null` to `file_exists()` under strict types and threw a `TypeError`, so the command never printed anything on an installation without `VERIFACTU_CERT_PATH` — including the new disabled warning.

## [1.6.0] - 2026-11-09

### Changed

- **The package now runs its migrations from `vendor/` and publishes none** (AID-1886). Schema ownership moves from `consumer-published-migrations` to `package-managed`: `composer update` + `php artisan migrate` is the whole install and upgrade. `verifactu:install` no longer publishes migrations (it still publishes config and translations) and the `lara-verifactu-migrations` publish tag is gone. The old mechanism was broken: `verifactu:install` copied only 3 of the 13 migrations, under a new timestamp on every run, so its "already exists" check never matched. The provider now loads the whole migrations folder, so a migration can no longer be shipped without reaching consumers (AID-186, AID-1626).
- **`php artisan migrate` refuses to run while the application keeps published copies of the package migrations.** It throws `PublishedMigrationsException` before the first migration, listing the files to delete; it never tries to create the schema twice. See `UPGRADE-1.6.md`: the copies are deleted and the database rebuilt with `migrate:fresh`, a path that holds only under the exception the owner signed on 2026-11-08 (review due 2026-11-23) and only while the installation holds no real Verifactu records. `migrate:fresh` drops every table in the database.

## [1.5.1] - 2026-11-04

### Fixed

- **A vetoed registry write now throws instead of returning an unpersisted `Registry`** (AID-1855). `RegistryManager::createRegistry()` and `createCancellationRegistry()` ignored the `false` that Eloquent's `save()` returns when a `saving`/`creating` listener vetoes the insert, so they dispatched `RegistryCreatedEvent`, announced the transition and returned a `Registry` with no row behind it; an issuer wrapping `register()` in its own transaction committed an invoice without a fingerprint. Both now raise `VerifactuException` inside the chain transaction, before any event, so the caller rolls back. The risk was conditional: neither the package nor its known consumers register such a listener. A consumer postcondition that re-reads the registry after `register()` keeps working and becomes a second line of defence.

### Removed

- **`phpseclib/phpseclib` is no longer a runtime dependency** (AID-1273). It had been declared in `require` since the initial package structure and was never used by `src/`, the tests or the docs; XML signing goes through `robrichards/xmlseclibs` alone. Consumers that relied on it transitively must require it themselves. Dropping it also removes the package from the phpseclib CVE-2026-84308 advisory surface (an X25519 timing issue the package never exercised) and avoids a future conflict: `xmlseclibs` 4 pins `phpseclib ~3.0`.

### Changed

- **CI tests the database series the stack freezes** (AID-1320). The MariaDB cells of the test and concurrency matrices move from `mariadb:12.3` to `mariadb:11.4`; MySQL stays on `mysql:8.4`. The supported engines are now declared in `composer.json` under `extra.requirements` (`mysql: >=8.4 <9.0`, `mariadb: 10.11.* || 11.4.*`), and Renovate is capped (`mariadb <11.5`, `mysql <8.5`) so it does not propose newer images. No runtime change.

## [1.5.0] - 2026-10-16

### Fixed

- **The retry sweeper obeys the chain order, and hold abandonment is recoverable** (AID-1673). Two defects measured against v1.4.1, both found by the clientes adversarial gate:

  - `SubmitRegistryToAeatJob::requeueAfterHold()` left the registry `PENDING` when it gave up after exhausting `retry.max_queue_holds`, and the default sweeper only picks `PENDING` rows when `retry.resend_pending` is on: a successor whose predecessor sat in `ERROR` for ~10 minutes was never sent. The give-up now **marks the registry `ERROR`** (`aeat_error`: `submission scheduling abandoned after exhausting the queue hold budget`), which the default sweeper recovers without enabling `resend_pending`. `resend_pending` keeps its meaning (rows created `PENDING` while submission was off, AID-1645). The marking never consumes a submission attempt — the submission never left for the agency — so a registry one attempt short of `EXHAUSTED` stays recoverable. The retry pass is also bounded to 80% of the sequential-lock lease, so it can never outrun the lock it holds.
  - `InvoiceRegistrar::retryFailed()` sent out of chain order. It now (1) holds the `fiscal_verification_queue` lock — a busy lock skips the whole pass, nothing attempted; (2) skips any candidate whose chain predecessor (`previous_hash` → the registry carrying it) is not filed at the agency; (3) stops the pass at the first submission failure instead of advancing the chain.

  The predecessor guard has one implementation, `RegistryManager::hasUnfiledChainPredecessor()`, shared by the job and the sweeper. `retryFailed()`'s `skipped` counter now means "selected but not attempted" (guard skips, hold-out remainder after a stop, or — for command consumers — a pass skipped because the sequential lock was busy). Behaviour change of the sweep: see `UPGRADE-1.5.md`.

## [1.4.1] - 2026-10-16

### Added

- **Synchronous fingerprint availability contract** (AID-1656). Documented in the README and pinned by a feature test: the chained fingerprint (huella, 64 uppercase hex) and the `previous_hash` chain link are readable synchronously through `Verifactu::status($invoice)` as soon as `register()` returns — they never wait for the AEAT submission or a queue. Relevant for consumers that deliver registered invoices downstream the moment they are issued (e.g. openmizan via larabill's outbox). No behavior change: the fingerprint was already computed inside the registry's own transaction at registration time.

### Fixed

- **Sequential AEAT submission order in `SubmitRegistryToAeatJob`** (AID-1671). The job — the only submission path of the flow where consumers create the registry synchronously at issuance (AID-1664) — took neither the `fiscal_verification_queue` lock nor any order guard, so with more than one worker a registry could reach the agency before the one its `previous_hash` references. It now (1) takes the same lock `ProcessInvoiceRegistrationJob` always held, with the same `OverlapLockStore::assertUsable()` gate, releasing it in `finally`, and (2) holds a record whose chain predecessor (the registry carrying its `previous_hash`) has not been filed at the agency yet.

  Holds **re-dispatch a fresh copy of the job** 10 seconds out (bounded by the new `retry.max_queue_holds` config key, default 60) instead of `release()`: with the default `retry.max_attempts` of 1, a released job is killed by the worker on re-pop before `handle()` runs again, and the registry would stay `PENDING` forever with `resend_pending` off. The fresh copy starts its own attempt budget; when the hold budget is exhausted the give-up is logged and the record stays `PENDING`. Note: with `resend_pending` off (the default) a record stranded by an exhausted hold budget is NOT automatically recovered — the same known limitation a pre-check failure always had. The job assumes a real async queue connection (as the sequential `fiscal_verification` design does); on a `sync` connection the hold re-dispatch resolves inline within the bounded budget. No schema or API change.

  Note: the `verifactu:retry-failed` sweep keeps its own `verifactu:retry-failed` lock and does not take the sequential lock or the chain-order guard; it selects `ERROR` records only. If your deployment runs the sweep concurrently with queue submissions, keep an eye on the ordering of records it re-submits.

## [1.4.0] - 2026-10-13

### Added

- **Typed submission outcomes** (AID-1626). Two new registry statuses:
  `accepted_with_errors` (AEAT registered the record with warnings; filed,
  sealed, never resent; the agency's lines persisted in
  `aeat_response.lineas`) and `exhausted` (submission budget spent). New
  `RegistryStatusEnum::isRegistered()`. New `RegistryStatusChangedEvent`,
  fired after commit for every real change of outcome including creation,
  and `RegistryRetriesExhaustedEvent`, fired once on the crossing. New config
  keys `retry.max_submission_attempts` (default 3), `retry.resend_pending`
  (default `false`) and `retry.pending_grace` (default 300 s). New
  `--include-exhausted` option on `verifactu:retry-failed`. See
  `UPGRADE-1.4.md`.
- **PHP 8.5 in the CI matrix** (AID-768). The `pest` matrix now runs
  PHP 8.3/8.4/8.5 × Laravel 12/13 × MySQL 8.4/MariaDB 12.3 (12 jobs). The
  `composer.json` constraint was already `^8.3`, so nothing changes for
  consumers — the difference is that the 8.5 support the constraint promises
  is now exercised on every pipeline instead of assumed.

### Changed

- **`verifactu:retry-failed` can resend `pending` registries** older than
  `retry.pending_grace` — only when `retry.resend_pending` is enabled (off by
  default), because a `pending` row may have been created on purpose with
  `submitToAeat: false` (AID-1626).
- **`verifactu:retry-failed` moves `error` registries at or past the budget to
  `exhausted`**, firing the new events; before, they silently dropped out of
  the retry query.
- **`markAsFailed()` writes `exhausted`** when a failure reaches the budget.
  `--max-attempts` keeps governing the run; unset, it reads
  `retry.max_submission_attempts`.
- **`verifactu:retry-failed` rejects malformed `--max-attempts` and `--limit`
  values** (`1O`, `18x`, `0`) instead of truncating them; before,
  `--max-attempts=1O` ran with a budget of 1.
- **`InvoiceRegistrar::retryFailed()` and `RetryFailedRegistriesJob` — not
  only the command — sweep over-budget `error` registries to `exhausted`**
  (and resend `pending` ones when `retry.resend_pending` is enabled), with the
  budget of the run. **`RetryFailedRegistriesJob` now takes the
  `verifactu:retry-failed` overlap lock** and does nothing while it is held.
  Like the command, **the job now throws `ConfigurationException` on a
  per-process cache store (`array`, `null`)**, where the lock would be
  decorative; before, it ran unprotected. Candidates are selected before the
  sweep, so a registry swept to `exhausted` gets its `--include-exhausted`
  attempt on the next run.
- **`Registry::isSubmitted()` and `hasErrors()` keep their 1.3 answers**:
  `isSubmitted()` is also true for `accepted_with_errors` (it was `sent`) and
  `hasErrors()` is also true for `exhausted` (it was `error`). Both predicates
  (and `RegistryContract`) were widened for that.
- **A `ParcialmenteCorrecto` / `AceptadoConErrores` answer is persisted as
  `accepted_with_errors`**, not `sent`; a duplicate `AceptadaConErrores`, not
  `accepted`; for that duplicate, `lineas` and `estado_envio` come from the
  duplicate answer (code 3000, `Incorrecto`), not from the original
  warnings. A data migration converts the legacy `sent` rows; its `down()`
  also reverts `exhausted` to `error` so a 1.3 install can load every row.
- `InvoiceRegistrar::submitToAeat()` resolves the submission budget before
  transmitting anything, so an invalid budget fails before the agency is
  contacted. An invalid `retry.pending_grace` (with `resend_pending` on) fails
  the run with a `VerifactuException`.
- `InvoiceRegistrar::retryFailed()` returns an extra `exhausted` key; `skipped`
  stays, always 0.

### Deprecated

- **`RegistryStatusEnum::isPending()` and `isSuccessful()`** (AID-1626): the
  first reports a registered `sent` record as pending, the second misses it.
  Use `isRegistered()`. Their answers are unchanged in 1.x.

## [1.3.1] - 2026-07-31

### Removed

- **`RetryFailedVerificationCommand`, a class Composer could never autoload**
  (AID-743). It declared `...\Console\Commands` while living in `src/Console/`,
  so every autoload strategy skipped it — `composer dump-autoload -o` warns and
  moves on, `class_exists()` returns `false` — and removing it can break
  nobody. Its `verifactu:retry-failed` signature duplicated the real command's,
  and it kept the retry-on-missing-registry semantics that AID-717 replaced
  with retry-on-ERROR-registry. A new architecture test now fails the build if
  any production class drifts from the PSR-4 map again.

- **Config keys `verifactu.lock.enabled` and `verifactu.lock.retry_delay`,
  which never did anything** (AID-746). No code ever read them: setting
  `VERIFACTU_LOCK_ENABLED=false` never disabled the sequential-processing
  lock, and `VERIFACTU_LOCK_RETRY_DELAY` never changed the job's fixed
  `release(10)` cadence. If your published copy of `config/verifactu.php`
  still carries them they are harmless — but any expectation built on them was
  never met. `lock.timeout` is read by both locks and stays. There is
  deliberately no switch to disable the locks: they guard the ordering of the
  fiscal chain, which is not a consumer preference. A new architecture test
  fails if a key published under `lock` has no matching read in `src/`.

## [1.3.0] - 2026-07-31

### Fixed

- **`Invoice::registry()` returned an undefined row when an invoice held more
  than one registry** (AID-734). The relation is singular by contract but the
  domain is 1→N: a subsanación (AID-137) adds a **second** `registration` row,
  and a cancellation adds another. `hasOne()` carried no order, so which row
  came back was whatever the engine returned first.

  **Behaviour change to be aware of.** For an invoice with more than one
  registry the relation now returns **the most recent one**, matching
  `Verifactu::status()`, which the README already documents as «latest registry
  of an invoice» — two APIs of one package must not contradict each other about
  the same invoice. In practice: after an amendment, code reading
  `$invoice->registry` (huella, CSV, AEAT status — the fields a consumer panel
  renders) now sees the **amendment** instead of the rejected record. That is
  the fiscally current state; the rejected one carries no CSV and a superseded
  status. Ordering is by `id`, not by `registry_date` — the latter is the key of
  `RegistryManager::getPreviousRegistry()`, which answers a different question
  (the head of the **global** chain).

- **Every «does this invoice have a registry?» check was blind to soft-deleted
  rows and to the registry type** (AID-741). `Registry` uses `SoftDeletes`, so
  the relation's `EXISTS` subquery carried `deleted_at is null`. Consequences,
  worst first:

  - `ProcessInvoiceRegistrationJob` blocked issuance. A predecessor in the same
    serie whose registration had been soft-deleted read as an unregistered gap,
    so `ensureSequentialOrder()` threw `RuntimeException` and **no later invoice
    of that serie and fiscal year could be registered**.
  - The job's own «already registered?» guard let such an invoice through to
    `register()`, where `assertNoRootRegistration()` — which does count trashed
    rows — refused it. The job then failed and logged
    `critical: Fiscal verification system BLOCKED`, a false alarm.
  - `verifactu:register --all` picked those invoices on every run and reported
    failures it could never resolve, so the batch never drained.
  - `verifactu:status` counted them as pending.

  All of these now use the new `Invoice::pendingRegistration()` scope, whose
  predicate is **identical** to `assertNoRootRegistration()`: `withTrashed()`
  plus `registry_type = registration`. An invoice whose registration was
  soft-deleted is **not** pending — the package refuses to register it anyway,
  and the chain links over what existed (AID-728).

  **Behaviour change in the counters.** Because the predicate now discriminates
  by type, an invoice holding **only a cancellation** — no alta — is reported as
  pending, where `doesntHave('registry')` hid it. That is a pathological state
  being surfaced, not a new one being created.

### Changed

- **The retry-overlap lock (AID-731) now has an empirical gate** (AID-735). It
  shipped with deterministic tests only — they prove the command skips while
  another pass holds the lock, but not that the lock holds under real
  concurrency. `tests/Concurrency/RetryOverlapForkTest.php` forks real
  processes, releases them on an absolute-time barrier, and asserts the tax
  agency was called **once**.

  The count is measured, not guessed: with the lock disabled, 2 passes already
  go red in 3 of 3 rounds on both engines, and the failure is total — N passes
  produce N transmissions, never fewer. Shipped at 4. Unlike the chain-fork gate
  this one has **no ceiling**: a pass that cannot take the lock returns
  immediately instead of queueing, so there is no timeout pressure to run into.
  Both figures and the reasoning live in the test's docblock, so nobody raises
  the number «for safety» later.

  No pipeline change was needed — the `concurrency` job already runs the whole
  directory against both engines, with its anti-skip guard and an asserted
  `pcntl`.

### Security

- **A registry the agency has ruled on can no longer be altered or deleted**
  (AID-220). The rule was decided and documented for v1.0, but its enforcement
  never reached the code: the design note still said «Enforcement is not yet in
  code», `Invoice::deleting` cascaded a soft-delete straight into a filed record,
  and nothing stopped a consumer from rewriting one.

  Once a registry is `SENT`, `ACCEPTED` or `REJECTED`, its fiscal artefact
  (`xml`, `signed_xml`, `hash`, `previous_hash`, `hash_generated_at`) and the
  identity it was filed under (`invoice_id`, `registry_number`, `registry_date`,
  `registry_type`, `subsanacion`, `rechazo_previo`, `amends_registry_id`) are
  immutable, and the record cannot be deleted. Corrections go through a
  **subsequent** record — `cancel()` or `amendRejected()` — as RD 1007/2023
  arts. 8 & 16 require. `REJECTED` is included deliberately: that record was
  presented too, and `amendRejected()` reads its persisted XML to prove the
  subsanación carries the same `IDFactura`.

  **Behaviour change to be aware of.** Deleting an invoice still soft-deletes
  its unfiled registries, but now **leaves the filed ones intact**. A
  soft-deleted invoice whose sealed registry is still alive is the correct
  outcome, not a leak: the invoice may go, the record the agency holds may not,
  for as long as the retention obligation lasts. Consumers that assumed the
  cascade removed everything should expect the filed rows to remain.

  The columns recording what the agency *answered* (`status`, `submitted_at`,
  `aeat_csv`, `aeat_response`, `aeat_error`, `submission_attempts`) stay
  writable — they are the conversation, not the artefact, and the package's own
  transitions need them.

  **Declared limit, stated rather than papered over.** The seal is enforced with
  Eloquent model events, and Eloquent fires none for query-builder writes, so
  `Registry::query()->delete()` and `DB::table(...)->update(...)` bypass it by
  construction. What is closed is the consumer's ordinary path
  (`$registry->delete()`, `->forceDelete()`, `->save()`). A test pins the limit
  so this statement cannot drift away from the code.

- **The package now refuses to run its overlap locks on a cache store that
  cannot share them.** Two guarantees ride on `Cache::lock()`: submissions stay
  sequential (`ProcessInvoiceRegistrationJob`), and two `verifactu:retry-failed`
  passes never race over one record (AID-731). Both are conditional on the
  consumer's cache store, and the package neither stated the requirement nor
  checked it.

  Measured, not assumed: the `null` store hands out a `NoLock` whose
  `acquire()` returns `true` **unconditionally** — every overlap check passes
  and nothing is ever serialised — and the `array` store returns a real lock
  that lives in the memory of a single process, so two queue workers never see
  each other's. On either, both guarantees were void, and silently.

  Both now throw a `ConfigurationException` naming the store and the setting to
  change, before the lock is taken. `file` and above are accepted; note that
  `file` is shared between processes of **one host**, so a multi-node consumer
  needs `database`, `redis` or `memcached`. That distinction is documented
  rather than enforced — the package cannot tell how many hosts it runs on.

  **Upgrade note.** If your app runs on `CACHE_STORE=array` or `null`, set a
  shared store before upgrading. Nothing changes for consumers already on
  `database`, `redis`, `memcached` or `file`.

### Added

- **`Invoice::registries()`** — the `HasMany` the domain actually has. Use it
  for anything reasoning over an invoice's whole chain; `registry()` stays as
  the singular accessor for the current record.
- **`Invoice::pendingRegistration()`** scope — «no registration of record»,
  counting soft-deleted rows and filtering by registry type.
- **`RegistryStatusEnum::agencyVerdictValues()`** — the `hasAgencyVerdict()` set
  as raw column values, for query-builder writes that cannot ask an instance.
- **`Support\OverlapLockStore::assertUsable()`** — the cache-store check above,
  should a consumer want to run it at boot rather than wait for the first lock.

## [1.2.0] - 2026-07-31

### Changed

- The fork-based proof that the fingerprint chain cannot be forked under
  concurrent writes (AID-264, guarding the AID-258 chain lock) **now runs in
  CI**, against both engines of the test matrix (MySQL 8.4 and MariaDB 12.3).
  It had never run in any pipeline: the file gates on `RUN_CONCURRENCY_IT=1`
  and nothing set it, so the most expensive invariant in the package — a fork
  means two records declaring the same predecessor, an invalid chain before the
  Spanish tax agency — was covered by no automated gate at all. The job fails
  if the test reports itself skipped, so an absent gate cannot be replaced by a
  gate that lies.
- The same test was hardened so its green means something (AID-710): the forked
  writers are released on an absolute-time barrier instead of one-by-one as
  they are created, the process count is now measured and documented instead of
  assumed, and a child that fails reports its real exception instead of a mute
  `exit(1)`. Verified by disabling the chain lock and confirming the test turns
  red on both engines.

- **The AEAT call no longer happens inside a database transaction** (AID-717).
  `register()`, `cancel()` and `amendRejected()` used to wrap registry creation,
  the SOAP call to the tax agency and the event in a single transaction, and
  `submitToAeat()` opened another one around the call itself. The transaction
  now ends where the record is durable, and the submission happens outside it.

  Three things this fixes:
  - The AID-258 chain lock is no longer held across the round trip to the
    agency. It used to be, so every other issuance queued behind the AEAT's
    latency and could time out waiting on the lock.
  - A record the agency had already accepted could be rolled back by anything
    that threw afterwards — a consumer listener on `InvoiceRegisteredEvent`, for
    instance — leaving the record filed at the AEAT and absent locally. That is
    no longer possible **when the caller is not already inside a transaction of
    its own**; the remaining half of that hole is closed by AID-725 below.
  - `markAsFailed()` was rolled back along with everything else, so a failed
    submission left nothing behind and `verifactu:retry-failed` had nothing to
    retry. The package's own retry mechanism was inert on this path.

  **Behaviour change to be aware of.** A failed submission now leaves the
  registry persisted in `ERROR` with `submission_attempts` incremented, instead
  of leaving no row at all. That is what makes it retryable — and it is
  deliberately the *same* record: same chain link, hash and registry number, so
  a retry re-sends it rather than creating a second link for one invoice. The
  consequence for consumers on the queued path is that **re-dispatching
  `ProcessInvoiceRegistrationJob` for that invoice now skips** (its
  `$invoice->registry()->exists()` guard fires). Use `verifactu:retry-failed`,
  which re-submits the existing record. Note also that a network timeout still
  leaves the remote outcome unknown; what changes is that there is now local
  state to reconcile it against.

- **Submitting to the AEAT from inside a transaction the caller opened is now
  refused** (AID-725). AID-717 moved the submission out of the transaction *this
  package* opens, but could do nothing about one the consumer already had open:
  nested, `DB::transaction()` is a SAVEPOINT, so the commit was a
  `RELEASE SAVEPOINT`, the record was not durable when the SOAP call left, and an
  outer rollback erased a record the agency had already accepted. The guarantee
  claimed in the AID-717 entry above held only for callers outside a transaction.

  `register()`, `cancel()` and `amendRejected()` now throw `VerifactuException`
  when asked to submit from a nesting level above
  `verifactu.transaction_guard.baseline_level` (default `0`, i.e. any caller
  transaction).

  **Only the damaging combination is refused.** Creating the record inside your
  own transaction without submitting is still supported and still the right way
  to compose issuance with its registry:

  ```php
  DB::transaction(fn () => $registrar->register($invoice, submitToAeat: false));
  // submit afterwards, once the row is durable
  ```

  Consumers on the queued path (`ProcessInvoiceRegistrationJob::dispatch(...)
  ->afterCommit()`) are unaffected: the job runs after the commit, outside any
  transaction. Test harnesses that wrap each test in a transaction
  (`RefreshDatabase`) set `baseline_level` to `1`; this does not disable the
  guard, since a transaction the caller opens is still one level above it.

- **One invoice now gets one root registration** (AID-726). Nothing used to stop
  a second one: there is no unique on `invoice_id`, and the unique on `hash` does
  not help because the hash includes the generation timestamp, so two attempts
  hash differently and both went in.

  The sequence AID-717 made reachable: submit → timeout → the record survives in
  `ERROR` → the operator re-runs `verifactu:register`, which is the natural
  reflex → a second chain link, with a new timestamp, hash and XML, for an
  invoice the agency may already have on file. `register()` and `cancel()` now
  throw `VerifactuException` instead, naming the existing record and pointing at
  `verifactu:retry-failed`, which re-sends it.

  The check runs inside the AID-258 chain lock, so two concurrent callers cannot
  both clear it, and it counts soft-deleted rows: the chain links over what
  existed, so a deleted root still holds its place.

  **`amendRejected()` is unaffected** — the «subsanación» of AID-137 is the one
  legitimate second registration, and it is recognised by its circumstances.
  No unique index was added: `UNIQUE(invoice_id, registry_type)` would break that
  flow, and a constraint invalidating already-persisted data would be a MAJOR
  under `VERSIONING.md`.

- **An AEAT «registro duplicado» answer is no longer treated as a rejection**
  (AID-727). The sequence: the agency accepts a submission, the response is lost
  to a timeout, the record stays in `ERROR`, `verifactu:retry-failed` re-sends it,
  and the agency answers *duplicado* — because it does already have it. That
  answer was classified as a validation rejection, so the record landed in
  `REJECTED`: terminal, without CSV, and not retryable. A record the agency holds
  as filed ended up locally as refused, with no automatic way out.

  This path was unreachable in v1.1.0, where a failed submission rolled back and
  left nothing to retry. AID-717 opens it, and with it the gap in the response
  taxonomy between «you refuse this» and «you already had it».

  Such a record now reaches `RegistryStatusEnum::ACCEPTED` — an existing case,
  already final and non-retryable — keeping the CSV when the answer carries one.
  **No new enum case was added**, so an exhaustive `match` in consumer code
  cannot break; but code that treats only `SENT` as «submitted» should now also
  accept `ACCEPTED`. Every idempotency guard in the package was updated
  accordingly (new `RegistryStatusEnum::isFiledAtAeat()`), so a reconciled record
  is never re-submitted.

  Reconciliation requires an explicit `EstadoRegistroDuplicado` signal naming a
  record the agency holds, and every line of the response must carry one; a
  mixed answer stays a rejection. List L21 of the AEAT web service description
  (`Veri-Factu_Descripcion_SWeb.pdf`, v1.0.3, p. 43) defines three values, and
  two of them mean filed:

  - `Correcta` — the previously filed record is correct.
  - `AceptadaConErrores` — it carries errors that do not cause its rejection.
    List L19 of the same document: «Se registra en el sistema».
  - `Anulada` — it was annulled. This one stays a **rejection**: what the agency
    holds is an annulled record, not ours, and reusing that number is refused
    for good (`FAQs-Desarrolladores.pdf` §6).

  Both filed states were verified against the AEAT external testing environment
  (prewww1), not against fixtures. Which of the two comes back depends on the
  quality of the **original** submission, not on whether it is on file: a record
  the sandbox accepted seconds earlier with a CSV is reported as
  `AceptadaConErrores`, because its submission was `ParcialmenteCorrecto`.
  Watch the gender when reading the spec — L19 spells the submission state
  `AceptadoConErrores`, L21 spells the duplicate state `AceptadaConErrores`.
  Any value outside the three stays a rejection: guessing «already filed» would
  stop retrying something that may never have been filed.

- **Fixed:** a submission whose response carried no CSV persisted `''` rather
  than `null` in `aeat_csv`, which has a UNIQUE index — so the *second* such
  record collided on it. `markAsSubmitted()` now accepts `?string`.

- **The fingerprint chain can no longer fork through a soft-delete, and
  verification no longer hides one** (AID-728). `Registry` uses `SoftDeletes`, so
  the global scope hid deleted rows from the two queries holding the chain up:
  `getPreviousRegistry()` and `verifyBlockchain()`. Delete head *B* of a chain
  `A → B → C` and the next record chained against *A* instead — leaving *B* and
  *C* both declaring the same predecessor, which is a fork, the one state the
  chain exists to make impossible. Nothing raised an alarm, because the tool
  whose job is to catch it excluded the deleted rows as well and reported valid.

  Both now walk `withTrashed()`: the chain links over what *existed*, not over
  what is still visible. `verifyBlockchain()` **reports** a deleted link as a
  chain error rather than walking around it.

  Preexisting, not introduced by this release — but AID-710 put the fork test in
  CI and this entry would otherwise have claimed an invariant that only held on
  the concurrency axis.

  **Deleting a registry is still permitted**; it is now visible. Note that
  `verifyBlockchain()` will report chains that were already carrying deleted
  links before upgrading. That is the pre-existing damage becoming visible, not
  new breakage.

- **A consumer listener that throws no longer rewrites the agency's answer**
  (AID-729). The `catch` in `submitToAeat()` covered the whole method body,
  including the `event()` calls dispatched *after* the definitive outcome had
  been persisted — so a listener defect was handled as a transport failure.

  After a **successful** submission the state held, but the caller received
  `AeatException::connectionFailed` for a submission that went through, and both
  the success and failure events fired for one operation. That false failure is
  what pushes an operator into re-registering, the dangerous path of AID-726.

  After a **rejection** the state was corrupted: the guard in `markAsFailed()`
  protected only `SENT`, so a terminal `REJECTED` became a retryable `ERROR` and
  the package would re-send something the agency had refused on validation
  grounds. `markAsFailed()` now refuses to overwrite any agency verdict (new
  `RegistryStatusEnum::hasAgencyVerdict()`).

  The `try` now covers the network call and nothing else. Outcome events are
  dispatched outside it, and a listener that throws is logged rather than
  propagated: the result is already durable and already returned, so the return
  value and the persisted state stay truthful about what the agency said.
  A genuine transport failure still throws, still marks the record retryable and
  still dispatches the failure event.

- **The bytes sent to the agency must still be the bytes the hash covers**
  (AID-730). v1.1.0 had no window between attempts: a failed submission rolled
  back and left no record. AID-717 opens one deliberately, and the CHANGELOG
  above sells it — rightly — as re-sending *the same* record: same link, hash and
  number. But sameness was guaranteed by the identity of the row, not by the
  immutability of its contents.

  The integrity attributes (`hash`, `previous_hash`, `hash_generated_at`, `xml`,
  `signed_xml`) were mass-assignable, and the client transmitted
  `signed_xml ?? xml` verbatim without checking it still matched the stored hash.
  A consumer observer or a data backfill was enough for a retry to present the
  agency different bytes under the same registry number.

  Those attributes are now **out of `$fillable`** — written only by the code that
  generates them — and a submission is refused, loudly, when the payload no
  longer matches the hash. Verified against the payload that actually leaves
  (`signed_xml ?? xml`), so tampering with the signed copy does not slip past.

  **Breaking for code that mass-assigned them.** `Registry::create([...])` or
  `$registry->update([...])` with any of those five keys now silently ignores
  them; use `forceFill()` if you genuinely need to. Model factories are
  unaffected (they already bypass `$fillable`).

- **Two retry passes can no longer overlap** (AID-731). `verifactu:retry-failed`
  neither claimed nor locked its candidates, so two overlapping runs could hand
  the same record to both and race to write its outcome. The command now takes a
  cache lock and skips when another pass holds it — a lock rather than the
  scheduler's `withoutOverlapping()`, because the consumer decides how the
  command is scheduled and the package must protect itself either way.

  The outcome writers (`markAsSubmitted()`, `markAsAccepted()`, `markAsFailed()`,
  `markAsRejected()`) now re-read the row under `lockForUpdate()`. A plain
  `refresh()` reads the `REPEATABLE READ` snapshot — the default on MySQL and
  MariaDB — so a worker could see a stale `ERROR` while another's `SENT` was
  still uncommitted, clear the guard, and write afterwards.

  Relevant now because AID-717 makes records in `ERROR` routine and this the main
  recovery path; before it, a failed submission rolled back and left almost
  nothing to retry.

### Fixed

- **Tags now build a pipeline** (AID-732). `workflow.rules` covered only
  `merge_request_event` and the default branch. A GitLab tag pipeline is neither
  — it has no `CI_COMMIT_BRANCH` — so tagging created no pipeline at all, and the
  artefact reaching consumers through Packagist was the one commit that had
  passed neither the engine matrix, nor the AID-710 concurrency gate, nor PHPStan,
  nor the tests. Packagist stable versions are immutable, so this could not be
  corrected after the fact by re-tagging. It became load-bearing in this same
  batch, which retired the GitHub Actions workflows: no other net was left.

The first two entries changed no runtime behaviour: that work left `src/`
untouched. The rest do, as their own notes say.

### Fixed

- The internal registry number is no longer derived from `COUNT(*) + 1` under a
  row lock (AID-715), which was broken in two independent ways:
  - **Deadlocks under concurrent creation.** Locking a `COUNT(*)` filtered by
    `whereDate(created_at)` took a *gap lock* on the very range every writer
    then inserted into. Measured with the chain lock temporarily disabled, that
    killed 7 of 8 concurrent writers with `SQLSTATE[40001] 1213 Deadlock`,
    identically on MySQL 8.4 and MariaDB 12.3. It stayed dormant in practice
    only because the AID-258 chain lock serializes writers upstream, so the
    correctness of the chain rested on a second mechanism covering this one.
  - **Number reuse after a soft delete.** `Registry` uses `SoftDeletes` but the
    UNIQUE index does not, so a soft-deleted row keeps holding its number while
    `COUNT(*)` stops seeing it. A single soft delete made the next registry
    claim a number that was still taken, and the insert failed on the
    constraint. No concurrency was needed to trigger this.

  The number is now `MAX` over the day's prefix including trashed rows, with no
  row lock: an issued number is never reused, and nothing locks a range. Format
  (`REG-YYYYMMDD-NNNNNN`) and existing data are unchanged, and the sequence
  continues from whatever the previous mechanism had issued, so no migration or
  data update is required. `registry_number` is a package-internal identifier —
  the number declared to the AEAT is `NumSerieFactura`, which is untouched.

## [1.1.0] - 2026-07-15

### Added

- Custom invoice models are now genuinely decoupled from the native
  `Invoice` table (AID-344): `Registry::invoice()` resolves the model class
  from `config('verifactu.models.invoice')` at runtime, and the hardcoded
  foreign key from `verifactu_registries.invoice_id` to `verifactu_invoices`
  has been dropped. Any Eloquent model (any table, integer primary key)
  implementing `InvoiceContract` can now be registered, cancelled and
  queried through the `Verifactu` facade. The `verifactu:register` command,
  `ProcessInvoiceRegistrationJob`, `verifactu:retry-failed` and
  `verifactu:status` remain native-`Invoice`-only (tracked separately) —
  see the README's "Custom invoice models" section.

### Fixed

- `RegistryManager` now persists `invoice_id` via `InvoiceContract::getId()`
  instead of the Eloquent `id` magic property (AID-344) — no behavior
  change for native mode, but the previous code silently bypassed the
  contract.

### Internal

- Modernize the Eloquent cast declarations: the `Invoice`, `InvoiceBreakdown`
  and `Registry` models now declare their casts via the `casts()` method
  (Laravel 11+ idiom) instead of the classic `$casts` property. Behavior-neutral
  — identical cast map and semantics, only the declaration form changed. Model
  configuration stays at the PHP level; no Laravel 13-only `#[Table]` native
  attributes are introduced, since those would break L12 consumers.
- Add the on-demand fork-based concurrency integration test for the AID-258
  chain-fork lock (AID-264): N real processes create registries concurrently and
  assert the fingerprint chain does not fork. Gated behind `RUN_CONCURRENCY_IT=1`
  and kept out of the CI suite (lives outside the PHPUnit testsuites). Verified
  sensitive — it detects the fork in 6/6 runs when the lock is disabled.

## [1.0.0] - 2026-06-27

First stable release. The public API (including the `src/Contracts/*` interfaces)
and the published database schema are now frozen under SemVer — breaking changes
require a MAJOR bump (see `VERSIONING.md`). "Stable" means the API and schema are
locked for the declared scope, not full Spanish-law coverage: the package keeps
its **honest-core, fail-loud** posture, rejecting unsupported AEAT cases with a
`ValidationException` instead of emitting fiscal XML the AEAT would reject. The
supported-vs-rejected matrix is documented in the README; the post-1.0 coverage
roadmap is tracked in AID-209.

### Added

- Amend-by-rejection «ALTA POR RECHAZO» (AID-137): a `REJECTED` initial
  registration whose unique key is provably **not** registered at AEAT can be
  re-sent, corrected, as a new chain link carrying `Subsanacion=S` +
  `RechazoPrevio=X`, with `amends_registry_id` pointing at the rejected record.
  The rejected record and its XML stay immutable. Blockchain verification now
  reads the hash inputs from each registry's persisted historical XML, not the
  mutable `Invoice`.

### Changed

- AEAT validation rejections (`EstadoRegistro = Incorrecto`) are now classified
  as `REJECTED` instead of a generic error state (AID-257) — the precondition
  for the amend-by-rejection flow: a record AEAT never accepted can be corrected
  and re-sent rather than staying stuck.

### Fixed

- Chain-fork lock (AID-258): the hash-chain head is now locked under concurrent
  registry creation. `acquireChainLock()` takes an exclusive lock on a sentinel
  row at the start of the registration transaction (both registration and
  cancellation paths) before selecting the previous link, so two concurrent
  creations can no longer read the same predecessor and fork the fingerprint
  chain. The chain is global per issuer.

### Internal

- Migrated the test suite from SQLite to the real MariaDB/MySQL engine, green
  dual-engine (MariaDB 12.3 + MySQL 8.4) in CI (AID-259); pinned the rule 1156
  IDOtro+02 × TipoFactura invariant (AID-228); standardized the README badge
  block (AID-241).
- Documented the schema versioning policy in `VERSIONING.md`: published
  migrations immutable from 1.0.0 (append-only), additive schema = MINOR,
  breaking schema = MAJOR, `src/Contracts/*` treated as stable API.

## [1.0.0-rc2] - 2026-06-21

### Added

- Intra-EU B2B service invoices (AID-223): `CalificacionOperacion` **N2** (no
  sujeta por reglas de localización) and the **`IDOtro`** recipient block for a
  foreign counterpart. A Spanish issuer's service to an EU VAT-registered company
  now emits N2 + `IDOtro` (NIF-IVA 02, no `CodigoPais`) instead of being rejected
  fail-loud — the case AEAT rejected as error 1100 (a foreign VAT emitted as
  `<NIF>`). S2/N1, E5, OSS, intra-community goods and `IDType` 07 stay rejected
  fail-loud. `Impuesto`/`ClaveRegimen` remain 01 (general regime). Validated
  end-to-end against AEAT Pruebas Externas on 2026-06-21 (EstadoEnvio Correcto,
  CSV `A-UA5R9QVEXRTWYQ`).

### Changed (BREAKING)

- `InvoiceBreakdownContract` gains `getCalificacion(): ?CalificacionOperacionEnum`
  (AID-223). Implementers must add the method; `null` preserves the previous S1
  behavior. Accepted within the 1.0 release candidate, before the public API
  locks at 1.0.0 — a breakdown's fiscal classification belongs on the contract,
  not behind an optional capability.

### Changed

- Demoted redundant `->info()` logs to `->debug()` (AID-208): intermediate steps
  ("Creating registry for invoice", "Creating cancellation registry",
  "Submitting registry to AEAT") and idempotency skips ("Registry already sent,
  skipping", "Invoice already has a registry, skipping") no longer emit at the
  default `info` level. Real transitions (registry submitted/sent, invoice
  registered) and all warning/error/critical logs are unchanged.

### Documentation

- Documented the logging privacy posture (AID-208): third-party fiscal PII in
  the SOAP payload is redacted and opt-in (AID-198); the issuer's own
  operational identifiers (invoice number/serie, registry number, ids, AEAT CSV)
  are kept for support traceability and controlled via `VERIFACTU_LOG_LEVEL`
  (recommend `warning` for restricted environments). No field-level redaction of
  these operational identifiers in v1.0.

## [1.0.0-rc1] - 2026-06-19

### Changed (BREAKING)

- Made `XmlBuilder` enforce Destinatarios × TipoFactura (AID-194, AEAT rules
  1189/1190): F1/F3/R1 now require a Destinatarios block (only F3 was enforced
  before) and F2/R5 (simplified) must not carry one — both fail loud with
  `ValidationException` (guard #8). 1189 requires an actually emittable recipient
  (`hasRecipient()` plus a non-null `getRecipient()`), and 1190 fires before the
  NIF guard. Added `InvoiceTypeEnum::requiresRecipientInV10Core()` ({F1, F3, R1}).
- Made `Invoice::isSimplified()` derive from `type` (AID-187): `type` is now the
  single source of truth for simplified-ness, deriving from `InvoiceTypeEnum`
  (F2/R5) instead of a separate stored `simplified` boolean that could disagree
  with it (e.g. `type=F2` with `simplified=false`). The `InvoiceFactory` default
  is now the deterministic `COMPLETE` (F1) — it previously emitted a random F1/F2
  with a recipient, which under the new derivation would be a simplified invoice
  carrying a recipient (contrary to AEAT rule 1190). The `simplified()` state now
  sets `type=F2`.
- Made `XmlBuilder` reject post-1.0 `TipoFactura` codes fail loud (AID-185). It
  now throws `ValidationException` for any `TipoFactura` outside the v1.0 core
  {F1, F2, F3, R1, R5}; R2/R3/R4 (Art. 80.3/80.4/"Resto") are XSD-valid but
  post-1.0, so `validate()` alone would not catch them. The codes remain in
  `InvoiceTypeEnum` for XSD conformance; added
  `InvoiceTypeEnum::isSupportedInV10Core()`.
- Made `XmlBuilder` fail loud for data outside the v1.0 honest core instead of
  silently emitting a default the AEAT would reject (AID-179). It now throws
  `ValidationException` for: `Impuesto` ∉ {01,02,03} (05 Otros is post-1.0);
  any `ClaveRegimen` other than the general regime 01 (special regimes — incl.
  04/08/10/20, which force a non-S1 calificación — are post-1.0); an exempt
  breakdown without an explicit `OperacionExenta` cause E1-E4/E6 (E5 requires
  IDOtro, post-1.0) instead of defaulting to `E1`; a non-NIF (IDOtro / foreign)
  recipient instead of defaulting `IDType` to `02`; and a `TipoRectificativa`
  outside {S,I} instead of collapsing it to `I`. `CalificacionOperacion` is now
  emitted from `CalificacionOperacionEnum::S1`. Added
  `RegimeTypeEnum::isSupportedInV10Core()` and
  `OperacionExentaEnum::isSupportedInV10Core()`.
- Rebuilt the AEAT code-list enums against the official XSD / lists (AID-178),
  the prerequisite for the v1.0 honest core:
  - `RegimeTypeEnum` (L8A/L8B): removed the invalid codes `12`/`13` (not in the
    XSD `IdOperacionesTrascendenciaTributariaType`, AEAT error 1246), fixed the
    mislabeled codes 08-15, added the missing 06/17/18/19/20/21, and added
    `descriptionFor(TaxTypeEnum $tax)` to resolve the IGIC (L8B) labels that
    diverge from IVA (L8A) for codes 17/18/19. Several case names changed.
  - `TaxTypeEnum`: removed `IRPF` (`04`) — not a valid `ImpuestoType` (AEAT
    error 1218); removed `isDirectTax()` (no direct-tax case remains).
  - `InvoiceTypeEnum`: renamed the rectificative cases to match the law —
    R2 `RECTIFICATIVE_SIMPLIFIED` → `RECTIFICATIVE_ART_80_3`, R4
    `RECTIFICATIVE_SUMMARY` → `RECTIFICATIVE_OTHER`, R5
    `RECTIFICATIVE_SUMMARY_SIMPLIFIED` → `RECTIFICATIVE_SIMPLIFIED_INVOICES`;
    fixed `isSimplified()` to F2/R5 only (R2 was wrongly included).
  - `OperationTypeEnum`: marked legacy (not an official AEAT list; ignored by
    the XML builder). Removed in this release together with the `operation_key`
    column (AID-186, see Removed below).

### Added

- End-to-end AEAT Pruebas Externas validation for the full v1.0 core
  (AID-203/AID-204): added F1 and R1 (rectificación por diferencias) scenarios
  to `RealSandboxSubmissionTest` alongside the existing F2/F3/R5-S and
  cancellation, and fixed a doubled-breakdown bug (an explicit breakdown stacked
  on the `InvoiceFactory` default added in AID-193) that had silently broken the
  skipped suite. All six scenarios validated live against AEAT on 2026-06-19
  (EstadoEnvio = Correcto). The sandbox tests stay skipped without a certificate.
- `CalificacionOperacionEnum` (L9), `OperacionExentaEnum` (L10) and
  `RectificativeTypeEnum` (L3) — typed definitions for the lists previously
  carried as hardcode / regex / raw string. Wiring into the builder lands in
  AID-179.
- XSD↔enum conformance guardrail test: asserts every code-list enum stays in
  sync with the official XSD enumerations (would have caught the 12/13 and
  IRPF=04 defects in CI).

### Removed (BREAKING)

- Removed the stored `simplified` boolean column (dropped via a new migration)
  and its `$fillable` / `$casts` / `@property` entries on the `Invoice` model
  (AID-187). `type` is authoritative; any row where `simplified` disagreed with
  `type` now follows `type`. `toArray()` / JSON no longer include a `simplified`
  key — call `isSimplified()` (kept on `InvoiceContract`) instead.
- Removed the dead `OperationTypeEnum` enum, the `operation_key` column (dropped
  via a new migration) and `getOperationKey()` from `InvoiceContract` and the
  `Invoice` model (AID-186). The enum mapped to no official AEAT list and the XML
  builder never read it, so it only let consumers express a non-S1 intent that
  was silently discarded — contrary to the fail-loud honest core.

### Fixed

- Registered the `drop_operation_key` (AID-186) and `drop_simplified` (AID-187)
  migrations in `LaraVerifactuServiceProvider::hasMigrations()`. AID-186 shipped
  the drop but never listed it, so `publishMigrations()` never copied it to
  consumers (the test suite loads the whole migrations folder, which masked the
  gap) — a published install would have kept the obsolete `operation_key` column.

### Upgrade notes

- BREAKING for code writing the `simplified` column directly: the column no
  longer exists and mass-assigning it is silently ignored. Replace
  `'simplified' => true` with `'type' => InvoiceTypeEnum::SIMPLIFIED` (or
  `RECTIFICATIVE_SIMPLIFIED_INVOICES`); read simplified-ness via
  `$invoice->isSimplified()` or `$invoice->getType()->isSimplified()`.
  `Invoice::toArray()` / JSON no longer include a `simplified` key.
- BREAKING for code referencing the removed/renamed enum cases — there are no
  aliases, so stale references fail loudly. Any persisted `regime_type` of
  `12`/`13` or `tax_type` of `04` was already invalid for AEAT and will no
  longer hydrate through the model cast; clean such rows if present.
- BREAKING for custom `InvoiceContract` implementations: `getOperationKey()` was
  removed — delete the method (and any `OperationTypeEnum` import) from your
  model. The `operation_key` column is dropped by a migration; rolling back that
  migration restores the column schema (default `'01'`) but not prior row values.

### Security

- Redacted AEAT SOAP traffic before it reaches the logs (AID-198). `AeatClient`
  no longer dumps the raw SOAP request/response on every send. A new
  `AeatLogSanitizer` masks fiscal personal data (NIF, names, amounts, dates,
  signature material, CSV — a denylist derived from the official XSD) while
  preserving codes/enums; it fails closed (placeholder, never the raw payload)
  and rejects `DOCTYPE` input (XXE). Payload logging is now opt-in
  (`VERIFACTU_LOG_SOAP_PAYLOAD`, default off) and, even when enabled, is always
  redacted on the `verifactu` channel — there is no raw-payload mode. Full stack
  traces are gated behind `VERIFACTU_LOG_DEBUG` (default off); SOAP
  `faultstring` and AEAT error text are passed through the redactor. The default
  log level moved from `debug` to `info`.

## [0.11.0] - 2026-06-16

### Added

- Substitution rectifications (`TipoRectificativa = S`) now emit
  `ImporteRectificacion` (XSD `DesgloseRectificacionType`): `BaseRectificada` +
  `CuotaRectificada` (mandatory) and `CuotaRecargoRectificado` (optional, recargo
  de equivalencia) (AID-142). This closes the 0.10.0 known limitation. Building a
  substitution rectification without the amounts now throws `ValidationException`
  before producing XML, instead of emitting XSD-valid XML that AEAT would reject.
- `InvoiceContract::getRectificationAmounts(): ?array` — returns
  `['base' => float, 'tax' => float, 'surcharge' => float|null]` for the
  substituted original invoice, or `null` when not applicable. The native
  `Invoice` model reads it from `metadata['rectification_amounts']`.
- Invoice type **F3** ("factura emitida en sustitución de facturas simplificadas")
  is now supported (`InvoiceTypeEnum::SUBSTITUTE`) and emits the `FacturasSustituidas`
  block — one `IDFacturaSustituida` per substituted invoice (AID-166). An F3 without
  a recipient (AEAT rule 1189) or without substituted invoices throws
  `ValidationException` before producing XML.
- `InvoiceContract::getSubstitutedInvoices(): array` — the invoices an F3 substitutes
  (`[['number' => string, 'issue_date' => Carbon]]`), `[]` when not applicable. Native
  mode reads `metadata['substituted_invoices']`.
- Amount magnitude is now validated against the XSD `ImporteSgn12.2Type` (max 12
  integer digits) before building XML (AID-168). Every monetary field
  (`CuotaTotal`, `ImporteTotal`, `BaseImponibleOimporteNoSujeto`,
  `CuotaRepercutida`, `BaseRectificada`, `CuotaRectificada`,
  `CuotaRecargoRectificado`) throws `ValidationException` when it exceeds the
  range, instead of emitting XSD-invalid XML that AEAT would reject. The sign and
  the two decimals do not count toward the limit; rounding is accounted for
  (`999999999999.999` rounds up to 13 integer digits and is rejected), and
  non-finite amounts (`INF`/`NaN`) are rejected too. `TipoImpositivo` (XSD
  `Tipo2.2Type`, a percentage, not an amount) is formatted separately and is not
  subject to this check.
- Equivalence surcharge (recargo de equivalencia) in the breakdown (AID-173): when
  a breakdown carries a surcharge, the registration XML now emits
  `TipoRecargoEquivalencia` (XSD `Tipo2.2Type`) and `CuotaRecargoEquivalencia` (XSD
  `ImporteSgn12.2Type`) after `CuotaRepercutida`, in XSD `DetalleType` sequence
  order. Rate and amount are a semantic pair: providing only one throws
  `ValidationException` before producing XML. `CuotaRecargoEquivalencia` inherits
  the AID-168 magnitude check.
- Percentage fields are now validated against the XSD `Tipo2.2Type` (finite,
  non-negative, max 3 integer digits) before building XML (AID-175). `formatRate()`
  — used by `TipoImpositivo` and `TipoRecargoEquivalencia` — throws
  `ValidationException` (naming the field) on a negative, non-finite, or
  out-of-range rate (counted after rounding, so `999.999` → `1000.00` is rejected),
  instead of emitting XSD-invalid XML.

### Changed

- **BREAKING (custom invoice models)**: `InvoiceContract` gained
  `getRectificationAmounts(): ?array` (AID-142) and `getSubstitutedInvoices(): array`
  (AID-166). Custom implementations must add both (return `null` / `[]` when not
  applicable). Native mode is unaffected.
- **BREAKING (enum)**: `InvoiceTypeEnum::RECTIFICATIVE_BY_SUBSTITUTION` (value `R3`)
  renamed to `InvoiceTypeEnum::RECTIFICATIVE_ART_80_4` (AID-167). The old name was
  misleading: per the official XSD `ClaveTipoFacturaType`, `R3` is "FACTURA
  RECTIFICATIVA (Art. 80.4)" (uncollectable debts), not a substitution. Substitution
  in Verifactu is `TipoRectificativa = S`, orthogonal to the invoice type. The
  backing value (`R3`) and the `isRectificative()` behaviour are unchanged; only the
  case name and its description ("Factura rectificativa (Art. 80.4)") changed. Update
  any reference to the old case name — a backed-enum alias is impossible (two cases
  cannot share the value `R3`), so this is a direct rename.

## [0.10.0] - 2026-06-11

### Added

- Rectificative invoices in the registration XML (AID-135): `RegistroAlta`
  now emits `TipoRectificativa` and, when the rectified invoices are
  identified, `FacturasRectificadas` with one `IDFacturaRectificada`
  (issuer NIF + serie/number + issue date) per entry. Fixes AEAT sandbox
  rejection 1114 ("Si la factura es de tipo rectificativa, el campo
  TipoRectificativa debe estar cumplimentado").
- `InvoiceContract::getRectifiedInvoices()` — returns the invoices
  rectified by this one as `[['number' => string, 'issue_date' => Carbon]]`.
  The native `Invoice` model reads them from
  `metadata['rectified_invoices']`.

### Changed

- **BREAKING (custom invoice models)**: `InvoiceContract` gained
  `getRectifiedInvoices(): array`. Custom implementations must add it
  (return `[]` when not applicable). Native mode is unaffected.
- `getRectificationType()` values are normalized when building the XML:
  `'S'` maps to AEAT substitution; anything else (including legacy adapter
  codes like `'R1'` or null) maps to `'I'` (incremental, por diferencias).

### Known limitations

- `ImporteRectificacion` (required by AEAT business rules when
  `TipoRectificativa` is `S`) is not emitted yet — substitution
  rectifications will need it before production use. Incremental (`I`)
  rectifications, the common modality, are fully supported.

## [0.2.0-alpha] - 2025-11-16

### 🚨 BREAKING CHANGES

#### Configuration Changes
- **Default queue name changed**: `verifactu` → `fiscal_verification`
  - **Action required**: Update your queue worker configuration
  - **Action required**: Update supervisor config to use dedicated queue
- **Default max retry attempts changed**: `3` → `1`
  - **Rationale**: Fiscal compliance requires manual verification of errors
  - **Action required**: Use `php artisan verifactu:retry-failed` command for retries

#### Job Behavior Changes
- **Sequential Processing**: Invoices are now processed in strict chronological order within same serie/fiscal year
  - **Critical**: Invoice N+1 cannot be verified before invoice N
  - **Critical**: Failed verification BLOCKS entire queue until resolved manually
- **Unique Lock**: Only ONE fiscal verification job can run at a time
  - **Action required**: Use SINGLE worker for `fiscal_verification` queue
  - **Configuration**: Supervisor should run max 1 process for this queue

### Added

#### New Features
- **Sequential Verification Logic** (ADR-001)
  - `ensureSequentialOrder()` method in `ProcessInvoiceRegistrationJob`
  - Validates no previous invoices are pending within same serie + fiscal year
  - Throws `RuntimeException` on sequential order violation
- **Unique Lock System** (ADR-002)
  - Cache-based lock prevents concurrent fiscal verification
  - Lock timeout: 300 seconds (configurable)
  - Retry delay: 10 seconds (configurable)
- **Manual Retry Command** (ADR-003)
  - New command: `php artisan verifactu:retry-failed`
  - Options: `--serie`, `--from`, `--to`, `--all`, `--dry-run`
  - Progress bar for batch retries
  - Confirmation prompt for safety
- **Configuration Section: Lock** (NEW)
  - `lock.enabled`: Enable/disable lock (default: true)
  - `lock.timeout`: Lock duration in seconds (default: 300)
  - `lock.retry_delay`: Retry delay in seconds (default: 10)
- **Test Suite for Sequential Processing**
  - 6 new tests validating sequential logic
  - Tests for serie/fiscal year isolation
  - Tests for job configuration
  - Tests for queue dispatch

### Changed

#### Job Configuration
- `ProcessInvoiceRegistrationJob::$tries`: 3 → 1
- `ProcessInvoiceRegistrationJob::onQueue()`: 'verifactu' → 'fiscal_verification'
- **No automatic retries**: Job fails permanently on error
- **Critical logging**: Failed jobs log as CRITICAL level

#### Error Handling
- Sequential order violations throw `RuntimeException` with descriptive message
- Lock acquisition failures release job with delay (non-fatal)
- All exceptions are re-thrown to fail job permanently
- `failed()` method logs critical messages for monitoring

#### Configuration Defaults
- `config('verifactu.queue.name')`: 'verifactu' → 'fiscal_verification'
- `config('verifactu.retry.max_attempts')`: 3 → 1
- `config('verifactu.retry.delay')`: Added (60 seconds)
- New config section: `lock` (enabled, timeout, retry_delay)

### Fixed
- Sequential processing prevents race conditions
- Lock system prevents parallel job execution
- No data corruption due to out-of-order verification

### Migration Guide

#### Step 1: Update Configuration
```bash
# Update .env
VERIFACTU_QUEUE=fiscal_verification  # Changed from 'verifactu'
VERIFACTU_RETRY_MAX_ATTEMPTS=1       # Changed from 3
VERIFACTU_LOCK_ENABLED=true          # New setting
VERIFACTU_LOCK_TIMEOUT=300           # New setting (5 minutes)
```

#### Step 2: Update Supervisor Configuration
```ini
; OLD Configuration (REMOVE THIS)
[program:verifactu-worker]
command=php artisan queue:work redis --queue=verifactu --tries=3

; NEW Configuration (USE THIS)
[program:fiscal-verification-worker]
command=php artisan queue:work redis --queue=fiscal_verification --tries=1
process_name=%(program_name)s
numprocs=1                           ; ⚠️ CRITICAL: Only 1 process
autostart=true
autorestart=true
```

#### Step 3: Monitor for Failed Jobs
```bash
# Check for failed verifications
php artisan verifactu:retry-failed --dry-run

# Retry specific invoice
php artisan verifactu:retry-failed 123

# Retry all failed invoices (with confirmation)
php artisan verifactu:retry-failed --all

# Filter by serie
php artisan verifactu:retry-failed --serie=A --from=2025-01-01
```

#### Step 4: Update Monitoring
- Monitor queue: `fiscal_verification`
- Alert on job failures (check logs for CRITICAL level)
- Alert if queue is blocked (no jobs processing for extended period)

### Why This Version?

This release introduces **critical fiscal compliance features** required for production use with Spain's AEAT Verifactu system:

1. **Sequential Processing**: Tax agencies require invoices to be registered in chronological order
2. **Unique Lock**: Prevents race conditions and ensures data integrity
3. **Manual Intervention**: Fiscal errors require human review, not automatic retries
4. **Audit Trail**: Critical logging ensures all issues are traceable

### Upgrade Risk

⚠️ **HIGH** - This is a breaking change that requires:
- Queue worker reconfiguration
- Supervisor restart
- Monitoring updates
- Team awareness of new error handling

✅ **Safe for alpha/beta users** - Existing database schema unchanged
✅ **Backward compatible** - Can override via ENV variables

## [0.1.0] - 2025-10-12

### Added - Phase 1: Base Structure
- Initial package structure following Spatie best practices
- Contract-based agnostic architecture
- Core contracts: InvoiceContract, RegistryContract, HashGeneratorContract, QrGeneratorContract, XmlBuilderContract, AeatClientContract, CertificateManagerContract
- Comprehensive enum system: InvoiceTypeEnum, TaxTypeEnum, RegimeTypeEnum, OperationTypeEnum, IdTypeEnum, RegistryStatusEnum
- Complete exception hierarchy: VerifactuException and 9 specialized exception classes
- LaraVerifactuServiceProvider with automatic service binding
- Verifactu Facade for fluent API
- Configuration file with native and custom mode support
- Support for Laravel 12
- PHPStan level 8 configuration
- Laravel Pint code style configuration
- Pest testing framework setup
- GitHub Actions CI/CD workflows
- Comprehensive documentation (README, CONTRIBUTING, CHANGELOG, GETTING_STARTED)
- Project-specific Cursor rules and guidelines

### Added - Phase 2: Core Services
- **HashGenerator Service**: Generate SHA-256 hashes according to AEAT specifications (14 tests)
- **QrGenerator Service**: Generate QR codes in SVG/PNG formats (10 tests)
- **XmlBuilder Service**: Build XML according to AEAT XSD schema (14 tests)
- **CertificateManager Service**: Manage digital certificates for AEAT authentication (6 tests)
- **AeatClient Service**: SOAP client for AEAT web services communication (8 tests)
- Complete test coverage: 52 active tests passing
- All services fully documented with PHPDoc
- Integration with certificate signing
- Proper error handling and logging

### Added - Phase 3: Models & Persistence
- **Invoice Model**: Eloquent model implementing InvoiceContract (12 tests)
- **Registry Model**: Eloquent model implementing RegistryContract (15 tests)
- **InvoiceBreakdown Model**: Eloquent model implementing InvoiceBreakdownContract (11 tests)
- Database migrations with proper indexes and constraints
- Model factories for testing and seeding
- Comprehensive model relationships (hasOne, hasMany, belongsTo)
- Soft delete support with cascade
- Type casting for enums, decimals, dates, and JSON
- Model feature tests with RefreshDatabase

### Added - Phase 4: Service Integration
- **RegistryManager Service**: Orchestrate registry operations
  - Create registries with hash generation
  - Manage blockchain integrity
  - Track submission status
  - Generate registry numbers
  - Retry failed submissions
- **InvoiceRegistrar Service**: Main orchestrator for invoice registration
  - Complete registration workflow
  - AEAT submission handling
  - Batch processing support
  - Retry logic for failed submissions
  - Blockchain verification
- Updated HashGenerator and XmlBuilder to work with Invoice models
- Service integration tests

### Added - Phase 5: Commands & Jobs
- **Artisan Commands** (4):
  - `verifactu:register` - Register invoices (single or batch)
  - `verifactu:retry-failed` - Retry failed AEAT submissions
  - `verifactu:verify-blockchain` - Verify blockchain integrity
  - `verifactu:status` - Show system status dashboard
- **Queue Jobs** (4):
  - `ProcessInvoiceRegistrationJob` - Full invoice registration process
  - `SubmitRegistryToAeatJob` - Submit registry to AEAT
  - `RetryFailedRegistriesJob` - Batch retry failed registries
  - `VerifyBlockchainIntegrityJob` - Verify blockchain integrity
- All jobs configured with retries, timeouts, and backoff
- Command and job tests (12 tests)

### Added - Phase 6: Events & Listeners
- **Events** (5):
  - `InvoiceRegisteredEvent` - Fired when invoice is registered
  - `RegistryCreatedEvent` - Fired when registry is created
  - `RegistrySubmittedEvent` - Fired on successful AEAT submission
  - `RegistryFailedEvent` - Fired on failed AEAT submission
  - `BlockchainVerifiedEvent` - Fired after blockchain verification
- **Listeners** (5):
  - `LogInvoiceRegistration` - Logs invoice registrations
  - `LogRegistryCreation` - Logs registry creations
  - `LogRegistrySubmission` - Logs successful submissions
  - `LogRegistryFailure` - Logs failed submissions
  - `LogBlockchainVerification` - Logs verification results
- Event-listener registration in ServiceProvider
- Comprehensive event logging with context data
- Event tests (6 tests)

### Added - Phase 7: AEAT API Integration
- **Real SOAP Client**: Production-ready AEAT web service integration
  - Automatic SSL certificate authentication (.p12/.pfx support)
  - Certificate extraction and temporary file management
  - Full WSDL support for both sandbox and production
  - Proper SOAP operation calls (`RegFactuSistemaFacturacion`)
- **XAdES-EPES Digital Signature**: XML signature using xmlseclibs
  - RSA-SHA256 signature algorithm
  - X.509 certificate embedding
  - Enveloped signature support
  - Proper canonicalization (EXC_C14N)
- **Enhanced AeatClient**:
  - Real certificate-based authentication
  - Detailed SOAP request/response logging
  - AEAT response parsing (CSV, EstadoEnvio, CodigoSeguro)
  - Comprehensive error handling
- **Enhanced CertificateManager**:
  - XAdES-EPES signature implementation
  - Full .p12 certificate support
  - Certificate validation and date checking
  - Private key extraction and management
- **TestAeatConnectionCommand**: New command to verify AEAT connectivity
  - Certificate information display
  - SOAP client initialization test
  - Available methods discovery
  - Connection troubleshooting
- **Dependencies**: Added robrichards/xmlseclibs for XML security
- **Configuration**: Updated endpoints and WSDL URLs for real AEAT services

### Status
- ⚠️ **BETA VERSION - NOT FOR PRODUCTION USE**
- ✅ Phase 1: Arquitectura base (100%)
- ✅ Phase 2: Servicios core (100%)
- ✅ Phase 3: Modelos y persistencia (100%)
- ✅ Phase 4: Integración servicios (100%)
- ✅ Phase 5: Commands & Jobs (100%)
- ✅ Phase 6: Events & Listeners (100%)
- ✅ Phase 7: AEAT API Integration (100%)
- 🚧 Phase 8: Testing & Documentation (50%)
- ⏳ Phase 9: Production hardening (planned for v1.0.0)
- **Total Progress: 92%**
- **Tests: 120/120 passing ✅**
- **PHPStan: Level 8 ✅ (12 legitimate framework false positives baselined)**
- **Code Style: PSR-12 ✅**

[Unreleased]: https://github.com/aichadigital/lara-verifactu/compare/v1.7.1...HEAD
[1.7.1]: https://github.com/aichadigital/lara-verifactu/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.5.1...v1.6.0
[1.5.1]: https://github.com/aichadigital/lara-verifactu/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.4.1...v1.5.0
[1.4.1]: https://github.com/aichadigital/lara-verifactu/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/aichadigital/lara-verifactu/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/aichadigital/lara-verifactu/compare/v1.0.0-rc2...v1.0.0
[1.0.0-rc2]: https://github.com/aichadigital/lara-verifactu/compare/v1.0.0-rc1...v1.0.0-rc2
[1.0.0-rc1]: https://github.com/aichadigital/lara-verifactu/compare/v0.11.0...v1.0.0-rc1
[0.11.0]: https://github.com/aichadigital/lara-verifactu/compare/v0.10.0...v0.11.0
[0.1.0]: https://github.com/aichadigital/lara-verifactu/releases/tag/v0.1.0


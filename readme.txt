=== WPHaven Connect ===
Contributors: itsjustxan, emboldtyler
Tags: admin, management
Requires at least: 6.0
Tested up to: 6.9.0
Stable tag: 0.38.0
Requires PHP: 7.4

Provides functionality to connect to the remote maintenance and management platform.

== Description ==

Provides functionality to connect to the remote maintenance and management platform.

== Changelog ==

= 0.38.0 =
* New: local Herd sites (home URL ending in `.test`) are always treated as development, even when a wp-config copied from production says `production`. They show the Development badge, block outgoing mail, and keep `/wp-admin` and `wp-login.php` working without the custom login slug.
* New: the app name is detected from Herd hosts (`<site>.test` and `<branch>.<site>.test`).
* New: `POST /wphaven-connect/v1/dev-login` gives the WP Haven browser extension one-click WP Login on Herd sites. It only answers requests from this machine (a `.test` home URL, the same host, a loopback address, no proxy headers) that carry the extension's `X-WPHaven-Dev-Login` header. Override with the `wph_dev_login_allowed` filter.

= 0.37.2 =
* Fix: plugins, themes and translations no longer auto-update on git-tracked sites. Enabling automatic minor core updates (0.32.0) also lifted WordPress's git-checkout guard for everything, so any plugin with its auto-update toggle on updated itself on the live site outside git. The guard is now lifted for core only.

= 0.37.1 =
* Fix: with a custom login slug set, the "check your email" page shown after a lost password request no longer redirects to a 404. The reset email was already being sent.

= 0.37.0 =
* New: attach files to support tickets sent to WP Haven. Attachments add to the list on each pick, oversized or unsendable files are refused with a message instead of being dropped, and an expired session shows a clear message. Support tickets are now limited to users who can edit posts.
* New: after a database transfer or content push, Breakdance and Elementor CSS caches are cleared so each builder rebuilds its CSS on the next page view. Previously the destination kept pointing at generated CSS files it didn't have, and pages loaded unstyled until someone regenerated the CSS by hand.
* Fix: media served from ASSET_URL no longer comes out as `https://production.comhttps://staging.com/wp-content/uploads/...` when the site's stored URL is http but the page is served over https. This also fixes the Media Library and builder editors on those sites.
* Fix: ASSET_URL now accepts `https://host`, `http://host`, `//host` or a bare `host`, and treats www and non-www as the same site when deciding what counts as production media.
* Fix: a database pull or content push into a site with ASSET_URL set now rewrites production page links, `siteurl` and `home` to the destination and only leaves production media alone. Previously every https production URL was left pointing at production, while http media URLs were repointed.
* Fix: www and non-www spellings of an environment's URL are both rewritten during a database pull, content push and live domain swap.
* Fix: content sync sends production-hosted media with its uploads-relative path, so the destination links the existing attachment instead of failing to match it.

= 0.36.1 =
* Fix: unchecked settings (live domain swap, link on first transfer, environment indicator, minor core auto-updates) no longer turn back on when the settings are saved again, including by an emBold WordPress Tweaks settings save.

= 0.36.0 =
* Content sync now transfers images embedded in ACF wysiwyg fields (at any nesting depth), not just post_content. Previously those images were invisible to a transfer's media manifest, so they never got sideloaded to the destination -- the `<img>` tag survived with its original source-site URL, which browsers render as the image's alt text once that URL 404s on the destination.

= 0.35.1 =
* Fix: Mailgun in API mode no longer sends real mail past the non-production mail block. It replaces wp_mail() and skipped the block until an admin visit deactivated the plugin
* Fix: a site that sets only the legacy WP_ENV, or no environment at all, is no longer treated as production. Unconfigured sites are inferred from the home URL (*.embold.net, *.wphaven.dev and staging.* read as staging), never from the request Host header
* The ?debug API bypass now needs WP_ENVIRONMENT_TYPE set explicitly; an inferred environment never opens it

= 0.35.0 =
* New public `app-name` REST endpoint so the WP Haven browser extension can recognize a site from any hostname, including dev copies in differently named workspaces

= 0.34.6 =
* Content sync now transfers ACF image, file and gallery fields nested in repeaters, flexible content, groups and clones, not just top-level fields
* Fix content sync remapping unrelated numeric meta values that matched a transferred attachment id; ids are now only remapped in ACF media fields

= 0.34.5 =
* Fix UUID content sync drift bug

= 0.34.4 =
* Version bump to fix WP version comparison downgrade warning

= 0.34.3 =
* Internal: Upgraded deployment pipeline to generate checksum-compliant release zips.

= 0.34.2 =
* Fix sites reading as "Not reporting" when a security plugin (WP Force Login and similar) rejects every unauthenticated REST request. Our own routes are now let past that lock; each one still runs its own permission check.
* The `?debug` query parameter, which skips the bearer token and IP allowlist on the health, server-info, php-info and Wordfence endpoints, now only applies on development environments. Staging and production ignore it, and a site that never sets `WP_ENVIRONMENT_TYPE` counts as production.

= 0.34.1 =
* Fix health error messages coming back empty. The sanitizing added for ModSecurity-fronted sites used a regular expression that failed to compile, blanking every error string it touched and logging a PHP warning each time. Paths and error signatures are scrubbed properly now, and URLs survive intact.
* Require three consecutive failures before mail is marked unhealthy, and report `consecutive_failures` on the email signal. A single bounced address no longer reads as a broken mail transport. Invalid and empty recipient addresses never count, since those are bad form submissions rather than delivery problems.
* Also mark mail unhealthy when two or more failures go an hour with no successful send in between. The consecutive count measures send attempts, not time, so a site sending a couple of mails a day would otherwise stay silent through a total outage.
* Report disk and SSL warnings as "recommended" on the Site Health screen rather than "critical". Both degrade gradually, so neither is the emergency that red implies.
* Widen the scheduled-post grace window from 15 to 30 minutes, so a post published slightly late by a busy cron run is not counted as missed.

= 0.34.0 =
* Fix: pulling a post that has never been transferred no longer fails outright when the target environment already has a matching item (same type + slug, or same post id) — the pull now adopts it and links the two, the same way a first push already did on its receiving end. Previously, only pushing could establish that first link, which meant content created directly in an environment that has no Push button (production) could never be pulled elsewhere.
* Add "Sync new from…" to the Posts/Pages/CPT list screens: scans the chosen environment for content of that type this site doesn't have a linked copy of yet, and lists what's missing. Matched items (same type + slug, or same post id) can be pulled in — with a per-item conflict check first, so anything edited locally more recently than the incoming version is flagged and excluded rather than silently overwritten — or just linked without touching their content at all, for environments that already have matching content built outside of a transfer (a database clone, a separate migration) and only need their records reconciled. Unmatched items are pulled in as new drafts. Failures are reported by item, not just a count.

= 0.32.2 =
* The editor panel now explains why it has no Push/Pull buttons instead of disappearing: either no other environments are configured, or every configured environment points at this site's own URL. The latter is easy to end up with — an environment whose URL matches the site it's running on is silently dropped from every target picker, since a site can't transfer to itself — so those rows are now flagged in red in the settings Environments table, where you fix them.
* Fix the transfer UI evaluating its own availability on plugins_loaded, before post types and their capabilities exist. Each screen now decides for itself, which is what makes the per-post-type capability check (products vs pages) reliable.

= 0.32.1 =
* The editor sidebar and list-screen Push/Pull buttons are now available to anyone who can edit the content — editors and above, and authors on their own posts — instead of elevated admins only. Each transfer is still permission-checked per item server side, and the post type's own capability applies (a shop manager gets them on products, not on pages). The full-page tools (Database, Uploads, Search & Replace, Compare) and the WP Haven Connect settings screen remain restricted to elevated admins.
* The block editor panel no longer appears when no other environments are configured, where it previously offered buttons that could only fail; the environment picker now shows even when there is only one target, so the destination is always visible.

= 0.32.0 =
* Add "Enable automatic minor core updates" (on by default, new Core Updates section): WordPress installs minor core releases — security and maintenance patches — on its own, as soon as they ship, while major and development releases stay manual. Because core is gitignored on our sites, this also stops WordPress treating the site as a version-controlled checkout, which was otherwise blocking every automatic update including per-plugin and per-theme auto-updates. Lockable with the WPH_AUTO_CORE_MINOR_UPDATES constant; the setting notes when AUTOMATIC_UPDATER_DISABLED or DISALLOW_FILE_MODS makes it moot.

= 0.31.1 =
* Content transfers now adopt an existing matching item on the destination the first time they run, instead of creating a duplicate — so pushing content between environments cloned from each other links them up rather than doubling them. Matched by same type + slug (or same post ID); never adopts a different content type. Toggle "Link Existing Content on First Transfer" in Connection Settings (on by default).

= 0.31.0 =
* Add bulk content transfer: on the Posts, Pages and custom-post-type list screens, tick several items and push them to — or pull them from — a chosen environment in one go, with an optional "overwrite if changed" toggle. Runs the same per-item transfer as the editor buttons, reporting how many transferred, were skipped, or failed. Non-production only.

= 0.30.0 =
* Add a "Compare" tab (second tab): a read-only divergence report against a chosen environment — exact table row counts (here vs there), uploads file counts and size, and per-post-type content divergence showing how many posts, pages, products and other types differ, exist only here, or only there. Nothing is changed; it's the "look before you transfer" companion to the other tools. Posts are matched by their WPHaven content id when present, otherwise by post ID (for environments that share a common database origin).

= 0.29.0 =
* Add a "Search & Replace" tab: find and replace arbitrary text across selected database tables, safe for PHP-serialized data (ACF, widgets, options). Includes a dry run that reports how many matches would be replaced before you commit. Works on any environment.
* The environment picker on the transfer tabs and editor no longer lists the current site as a destination (you can't transfer a site to itself).

= 0.28.0 =
* Add "Live Domain Swapping on Saves" (on by default): when a post, page, product or custom post type is saved, any other environment's URLs in the content and ACF fields are automatically rewritten to this site's URL — so pasting blocks copied from another environment no longer leaves stale domains behind. Toggle it in Connection Settings.
* Database syncs now rewrite every configured environment's domain (not just the source) to the current site's URL.
* Both now shield ASSET_URL-hosted media, so production-served images are never repointed to another environment (also fixes stale media URLs on database pulls).

= 0.27.0 =
* Add a "Full Transfer" tab: a one-click full Database + Uploads transfer to or from a chosen environment (runs the existing transfer flows back to back). Requires typing a per-direction confirmation phrase ("I am pushing to <env>" / "I am pulling from <env>") and shows a reminder that it does not deploy code — deploy that separately and make sure the destination's git is up to date first.

= 0.26.0 =
* Uploads Sync gains an optional "Add new files to the destination Media Library" toggle (off by default) that registers transferred originals as attachments. Registered files get new IDs on the destination; to keep IDs matching the source, run a Database Transfer of wp_posts and wp_postmeta instead (overwrites those whole tables).
* Transfers now target a chosen environment, not just production. Configure a modular list of environments (production/staging/maintenance, plus extras like "new"/"old" for server moves) and pick the destination when you push or pull content, tables, or uploads.
* Add an "App Name" setting at the top of the settings page — auto-detected from the hostname on staging/maintenance/dev — used to identify the site and populate the environment list.
* Add a "Populate Environment List from WP Haven" button that fetches this site's environment domains and updates matching rows (custom rows are kept).
* Environment labels are always saved lowercase, so "Production" and "production" can't diverge; the row labeled "production" is the only one that requires typing a confirmation phrase to overwrite (other destinations use a plain confirm).
* Transfer requests now use the REST query-string form, so destinations that block POST to /wp-json/ at the web server still work.

= 0.25.0 =
* Add an "Uploads" tab that syncs the wp-content/uploads directory between this environment and production, in either direction. Pair it with a Database Transfer so migrated content finds its media.
* Additive by design: files missing on the destination are copied over (optionally also files that differ), and nothing is ever deleted.
* Transfers compare file manifests first and only move what's needed, chunk large files by byte range, show a progress bar, and are idempotent (re-running only moves what's still missing). Available on non-production environments only.
* Database Transfer now advises taking a RunCloud on-demand backup from WP Haven before pushing (there is no in-plugin snapshot).

= 0.24.0 =
* Add a "Database Transfer" tab to the WP Haven Connect settings page (the existing settings become the first tab).
* Select any tables and Send to Production or Pull from Production; the destination tables are overwritten and the source domain is rewritten to the destination's throughout, safely handling PHP-serialized data.
* Each table is imported into a temporary table and swapped into place atomically; the old table is renamed aside only during the swap and dropped as soon as it succeeds (kept only if the transfer fails) — so the live table is never empty mid-transfer. There is no persistent backup, and the destination needs transient free disk roughly equal to the largest table being transferred.
* Transfers are chunked with a live progress bar, and each direction requires typing an exact confirmation phrase before it will run. Available on non-production environments only.
* Known limitations: multisite blog tables and non-prefixed tables are out of scope; very large tables are slower over the chunked transfer.

= 0.23.0 =
* Add Content Transfer: send an individual post, page or custom post type to production (or pull the production version back) right from the editor, on both the block and classic editors.
* Add a "Connection Settings" section with a Production URL field and an editable, regenerable environment connection secret that must match across every environment.
* Transfers copy the post, its custom fields (including ACF and Yoast, which store as post meta), assigned terms, the featured image and images embedded in the content. Media files are embedded in the transfer payload so they import reliably even when the source environment is not publicly reachable; production-hosted media is linked rather than re-uploaded.
* The source site's domain is automatically rewritten to the destination's across content, excerpt and meta, so references to the origin environment are repointed on arrival (ASSET_URL production media is left untouched).
* Transfers preview a summary before applying, land new items as drafts, keep the target's publish status unless explicitly published, snapshot the target before overwriting, and warn when the target changed more recently.
* Known limitations: nested ACF (repeater/flexible/clone) media, Yoast primary category and OG image IDs, and WooCommerce galleries/variations are not remapped in this version.

= 0.22.0 =
* Add a protected `/health` endpoint (and `wp wphaven health` command) reporting WP-Cron, email delivery, disk usage, PHP fatals, missed scheduled posts, and SSL certificate expiry.
* Surface the same signals on the WordPress Site Health screen.
* Allow authenticating the monitoring endpoints with a per-site bearer token in addition to the IP allowlist.
* Show the admin-bar environment indicator to all content editors, not just WP Haven staff, so non-production is obvious to anyone editing.

= 0.21.1 =
* Maintenance release: repair the automated build/release pipeline so distribution archives publish correctly. No functional changes to the plugin.

= 0.21.0 =
* Automatically bypass custom admin login obfuscation on `embold.dev` dev domains so `/wp-admin` and `wp-login.php` keep working. Override with the `WPH_DISABLE_LOGIN_BYPASS` constant or `wph_login_obfuscation_bypassed` filter.

= 0.20.1 =
* Fix conflict detection to only show when the admin login slug is set, make styling consistent with other notices.

= 0.20.0 =
* Add settings link to plugin list row.
* Allow setting 404 page for admin slug redirection.
* Plugin conflict detection - warn when WPS Hide Login plugin is active.

= 0.19.3 =
* Allow installation via git clone again by re-including vendor in git.
* Add checks if required plugin folders are missing.

= 0.19.2 =
* Fix fatal error during uninstall.

= 0.19.1 =
* Fix fresh plugin install missing composer vendor directory.

= 0.19.0 =
* Add update commit message generator.
* Update Docker development configuration build process and doc.
* Add plugin options page with settings.
* Update disable mail function for compatibility with equivelant embold-wordpress-tweaks feature.
* Fix magic login expired token notice when already logged in.
* Move notice suppression to embold-wordpress-tweaks.
* Fix custom admin login slug to properly handle password reset flows and prevent redirect loops.

= 0.18.1 =
* Fix issue with support ticket always showing the success message

= 0.18.0 =
* Create support tickets right from the WordPress dashboard

= 0.17.1 =
* Fix errors with PHP 7.4, replaced match statement with switch

= 0.17.0 =
* Add Custom Admin Login Provider to hide default WordPress admin/login URLs via WPH_ADMIN_LOGIN_SLUG constant
* Add configurable textdomain notice suppression via WPH_SUPPRESS_TEXTDOMAIN_NOTICES constant (defaults to true in development)
* Add Environment utility class for centralized environment detection across providers
* Update environment indicator admin bar badge with new WP Haven brand colors and improved styling
* Fix custom admin login redirect loops and unauthorized access handling
* Add cross-platform development support with comprehensive Copilot instructions for Windows, macOS, and Linux

= 0.16.2 =
* Re-release 0.16.1 to fix missing commit reference. *

= 0.16.1 =
* Add margins around environment indicator.

= 0.16.0 =
* Improved Docker setup with database health checks and environment configuration to resolve startup warnings.
* Added GitHub Action to automatically set plugin version from Git tag during release.
* Added ElevatedUsers gatekeeper function from embold-wordpress-tweaks.
* Refactored and restyled the admin bar environment indicator.
* Bump 'Tested up to' version.

= 0.15.0 =
* Add Docker Compose configuration for local development environment

= 0.14.0 =
* Allow Mailgun "Test Configuration" button to still work when mail is disabled. Add CLI command to send test email.

= 0.13.0 =
* Add terminal command `wp homepage edit` to return the admin URL of the home page

= 0.12.1 =
* Set transient if WP isn't completely dead to only send the error to WP Haven every 5 minutes

= 0.12.0 =
* Allow sending email in local or staging by setting DISABLE_MAIL to false in the wp-config.php of local or staging.

= 0.11.0 =
* Add bot likelihood, user agent, IP address, referrer, and more to error monitor

= 0.10.0 =
* Block sending emails on local, development, maintenance, and staging environments

= 0.9.6 =
* Don't notify WP Haven Wordfence API about files that have been ignored

= 0.9.5 =
* Use the same error filter as the WP Core for what is considered worth notifying about

= 0.9.4 =
* Don't handle shutdown when not in an error state

= 0.9.3 =
* Add a pretty printed and more helpful stacktrace

= 0.9.2 =
* Filter out all notice types, warning types, and non-production domains from this end of the API

= 0.9.1 =
* Enqueue environment indicator stylesheet on the frontend for logged in users

= 0.9.0 =
* Display an environment indicator in the admin bar

= 0.8.1 =
* Disable error handler notifications for anything non-critical

= 0.8.0 =
* Enable the full error monitor

= 0.7.0 =
* Globally block WooCommerce tracking

= 0.6.0 =
* Isolate the class autoloader to avoid conflicts from any other composer.json

= 0.5.0 =
* Query for notices from WP Haven and show alert to go check dashboard

= 0.4.3 =
* Remove unused WP CLI call

= 0.4.2 =
* Combine PHP and DB API routes into one /server-info route. Add a wp-cli command for fetching it

= 0.4.1 =
* Fix for the PHP Basic version number string

= 0.4.0 =
* API endpoints for PHP and DB information

= 0.3.4 =
* Whitelist the office static IP

= 0.3.3 =
* Allow production IP to fetch Wordfence alerts

= 0.3.2 =
* Disable sending Slack notifications until site is live due to htpasswd

= 0.3.1 =
* Only try to push errors to Slack if there's a domain set, aka ignore terminal errors

= 0.3.0 =
* Get the first admin user registered if requested user is missing

= 0.2.0 =
* Fallback to another URLs assets by setting ASSET_URL constant in wp-config

= 0.1.0 =
* Error handling and reporting

= 0.0.5 =
* Revamp the magic login link

= 0.0.4 =
* Add cookie

= 0.0.3 =
* Add Wordfence API

= 0.0.2 =
* Clean up readme

= 0.0.1 =
* Initial commit with custom CLI command

=== Sheepname ===
Contributors: galacticgroup
Tags: cdn, antispam, request signing, forms, cache
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Verify signed requests, protect forms with Sheepname Anti-spam, and clear your site's CDN cache from the WordPress toolbar.

== Description ==

Sheepname connects WordPress to [Sheepname CDN](https://sheepname.com/#home-cdn-heading). Once your site runs through the CDN, your WordPress team can use the toolbar without a Sheepname login or API key.

= Request signing =

The lock beside the sheep shows whether WordPress could verify the CDN signature on the request for the current page. Administrators can check the status in **Settings > Sheepname** before deciding whether to require a valid signature on every request that reaches WordPress. Blocking is off by default.

= Sheepname Anti-spam =

Filter automated submissions on contact forms, signup forms and other custom forms. The `[sheepname_antispam]` shortcode displays a browser check. Your form handler must also check the result on the server before sending an email or saving a submission. See **Installation** for the PHP integration.

= CDN cache =

After replacing an image or updating a stylesheet, Administrators and Editors can select **Purge cache** in the toolbar. Sheepname clears cached files for the exact hostname in your Site Address, including any www prefix. The toolbar confirms when Sheepname accepts the request. Saving a post never triggers a purge.

Learn more about [Sheepname CDN for WordPress](https://sheepname.com/#wordpress-cdn).

== Installation ==

Already using the earlier **Sheepname CDN** package? Deactivate it before activating **Sheepname**. WordPress treats the two packages as separate plugins.

1. Confirm that your site's public hostname uses Sheepname CDN and serves the site over HTTPS.
2. Install and activate **Sheepname** in WordPress.
3. Sign in as an Administrator or Editor to see the sheep and the signature status in the WordPress toolbar. Cache purges work without further setup.

= Set up request signing (optional) =

The toolbar lock shows the current WordPress request. A closed green lock means the signature was verified. An open light lock means it is missing. An open red lock means verification failed, for example because the signature expired or the key was unavailable. The sheep's red background separately indicates a failed browser check.

1. Enable request signing for the public hostname in Sheepname CDN settings. ML-DSA-44 requires PHP 8.4 or newer with OpenSSL 3.5 or newer and ML-DSA support. For servers with Sodium you can select Ed25519 instead.
2. Click the toolbar lock as an administrator or visit **Settings > Sheepname**. WordPress automatically retrieves the public keys and verifies the current request. A green lock means you can enable enforcement. If verification fails, follow the advice on the settings page.
3. Optionally select **Require signed requests** and save. This is off by default. Both the settings page and the save request must verify. WordPress will return HTTP 403 for missing, invalid, expired or reused signatures, including login, Dashboard, API and form requests.

Use the same CDN hostname for the site, admin area, webhooks and HTTP jobs. Check that the origin serves HTTPS and the server clock is accurate. The signature covers request metadata only. Continue to verify form data, permissions and nonces. Static files and cache responses served before WordPress loads the plugin are outside this check.

Disable **Require signed requests** before switching off CDN signing. If you lose dashboard access, restore CDN signing or run `wp option delete sheepname_require_signed_requests --skip-plugins=sheepname` with WP-CLI on the site.

= Add Sheepname Anti-spam to a form (optional) =

1. Place `[sheepname_antispam]` inside the form.
2. In the PHP handler for that form, require `\Sheepname\CDN\Captcha::verified()` to return true on POST before processing the submission. Keep your existing nonce checks and submission limits.
3. Restrict direct access to the origin to prevent forged headers. WordPress checks the exact `X-Sheepname-IP-Classification: captcha` header set by Sheepname. With **Require signed requests** enabled, the CDN signature must cover that header.

= Clear the CDN cache =

Select **Purge cache** beside the sheep in the toolbar. On mobile, tap the sheep icon. When you see **Cache purge requested**, Sheepname has queued the request. It may take a moment to reach the CDN.

== Frequently Asked Questions ==

= Can I check request signatures without blocking visitors? =

Yes. Enable request signing in Sheepname CDN and leave **Require signed requests** off in WordPress. Check the lock while visiting your site and dashboard. Confirm that your login page, API clients and webhooks also use the CDN before you turn on blocking.

= Does Sheepname Anti-spam protect every form automatically? =

No. Each form needs the widget and a server-side check. If you use a form plugin, its integration must check the result before it accepts a submission.

= Do I need a Sheepname account to clear the cache? =

No. A domain administrator sets up Sheepname CDN. Once it is active, WordPress proves control of the site for each purge. The plugin needs no password, access token or API key.

= Which cache does the button clear? =

Only the Sheepname CDN cache for the exact hostname in **Settings > General > Site Address**. A site at `https://www.example.org` can purge `www.example.org` only. Sites that share a hostname also share its cache, even if they live at different paths. Browser caches, local page caches and other hostnames are unaffected.

= Who can use the button? =

Administrators and Editors have access by default. Site owners can grant or deny the `sheepname_purge_cache` capability explicitly. The toolbar must be visible. In a multisite network, use the individual site's toolbar.

= Why is the sheep in my admin bar red? =

Your browser could not confirm the Sheepname proxy on this hostname. When the toolbar button is visible, it makes one cookie-free GET to `/.sheepname/check`. Check the hostname, proxy routing and connection. The purge button still works independently.

= Why did cache purge verification fail? =

Sheepname must be able to send a public HTTPS POST request to `/wp-admin/admin-ajax.php` on this hostname without redirects or a login prompt. Check whether a firewall blocks the `sheepname_cdn_proof` action. Keep the rest of the dashboard protected.

Sites whose WordPress AJAX handler is available only in a subdirectory or on a separate admin hostname cannot use this verification method. The server must be able to handle two PHP requests at once. Multiple web servers must share WordPress transients.

= What does a rate limit mean? =

Wait for the indicated time before trying again. Sites sharing a hosting server may share an outgoing IP address and its request limit.

= Where can I get help? =

For help with the CDN service, visit [Sheepname.com](https://sheepname.com/) or email support@sheepname.com. Include the hostname and the error message. Keep passwords and login details private.

== Screenshots ==

1. The sheep marks the Purge cache button in the WordPress toolbar.
2. The toolbar confirms when Sheepname accepts a purge request.
3. On a phone, tap the sheep icon to request a purge.

== External services ==

[Sheepname.com](https://sheepname.com/) is a service of [Galactic Group B.V.](https://galactic-group.nl/). The plugin contacts the Sheepname API only when an authorized user selects **Purge cache**. Enabling Anti-spam on a form also loads the widget at `/.sheepname/captcha.js` from the same domain.

When checking a signed request, the plugin retrieves public keys from `https://waf.sheepname.com/security/public_keys.json`. This includes the toolbar and settings page even when enforcement is off. The WAF sees the server's outbound IP address, plugin version and any cache validator. The plugin sends no visitor data or signature to the WAF. It caches keys for up to 24 hours, checking for updates after 12 hours or on an unknown key ID.

On page load, the widget automatically requests a browser check via `/.sheepname/challenge`. When needed it submits the browser proof to `/.sheepname/verify`. The CDN processes the site hostname, client IP and proof to prevent automated submissions. The exemption lasts six hours by default for this site and IP. These calls exclude cookies and form contents.

WordPress sends the site's public hostname and the verification method to `https://api.sheepname.com/v1/cdn/purge/challenge`. It submits the signed challenge to `https://api.sheepname.com/v1/cdn/purge/verify`. Both requests identify the plugin and its version. Sheepname sees the server's outgoing IP address and uses it to limit requests. The plugin sends no WordPress account details, cookies or page content to the API.

Sheepname sends a random token to the read-only `sheepname_cdn_proof` action on the same hostname. WordPress returns the token and a digest of the challenge. WordPress removes the temporary proof after verification and it expires within two minutes. This callback cannot start a purge.

Read the [Sheepname privacy notice for purge requests](https://sheepname.com/#wordpress-cdn-privacy).

== Changelog ==

= 1.3.1 =
* Update the plugin description, setup instructions and directory banner to cover request signing, form anti-spam and CDN cache controls.

= 1.3.0 =

* Show the signature status of the current request in the toolbar.
* Add optional site-wide verification with ML-DSA-44 or Ed25519 and protect the activation request.

= 1.2.1 =

* Render the same compact Anti-spam widget and Powered by Galactic Group badge on every WordPress theme.

= 1.2.0 =
* Mark the admin bar button in red when the Sheepname proxy cannot be detected.
* Add the optional Sheepname Anti-spam shortcode and a server-side check for protected forms.

= 1.1.2 =
* Use Sheepname as the plugin name. Add plugin and privacy links, toolbar screenshots and guidance on verification and access.

= 1.1.1 =
* Identify the Sheepname purge button by its sheep icon and tooltip.

= 1.1.0 =
* Verify ownership through a dedicated read-only WordPress AJAX action. Sites can now purge even when the web server blocks the .well-known directory.

= 1.0.0 =
* Initial release with manual, hostname-specific cache purges from the toolbar.

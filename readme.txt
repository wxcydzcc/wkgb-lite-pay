=== WKGB Lite Pay ===
Contributors: wxcydzcc
Tags: epay, membership, points, paid content, downloads
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight Epay-compatible points recharge, memberships, paid content, and protected downloads.

== Description ==

WKGB Lite Pay lets signed-in users recharge points through an Epay-compatible gateway and spend those points on memberships, protected post sections, and downloads. It does not require WooCommerce.

Features include signed webhooks, idempotent recharge processing, transactional point spending, monthly/annual/lifetime memberships, secure download redirects, a responsive member center, and Chinese/English interfaces.

See README.md and README.zh-CN.md for complete setup and security guidance.

== Installation ==

1. Upload the `wkgb-lite-pay` folder to `/wp-content/plugins/`, or install the release ZIP from WordPress.
2. Activate the plugin.
3. Open Membership & Downloads > Payment Settings.
4. Configure the HTTPS Epay URL, merchant ID, merchant key, exchange rate, minimum recharge, and membership prices.
5. Exclude the member center, webhook, return, and `admin-post.php` paths from page caching.
6. Test with a low-value real transaction before production use.

== Frequently Asked Questions ==

= Does this require WooCommerce? =

No.

= Does it charge memberships directly through Epay? =

Users first recharge points through Epay, then spend points on a membership or content.

= Are plugin data removed on uninstall? =

No. Financial and entitlement data are retained to prevent accidental loss.

== Changelog ==

= 1.1.1 =

* Added guest-only Login and Register buttons to the header navigation.

= 1.1.0 =

* Added complete English localization and bilingual documentation.
* Prepared the plugin for public open-source distribution.

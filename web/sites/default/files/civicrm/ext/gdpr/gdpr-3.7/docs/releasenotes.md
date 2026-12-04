# Release Notes

Releases are tagged `{major}.{minor}.{patch}`; tags up to 3.7 use two-part numbers, some with a `v` prefix. Merge request numbers (!) refer to https://lab.civicrm.org/extensions/gdpr; bare issue numbers (#) up to 3.3 refer to the original GitHub repository, and gdpr# to lab.civicrm.org issues.

## 3.8.6 (2026-11-25)

* !375 Fix the communication preferences on the event registration thank-you page with CiviCRM 6.21 and later, which no longer pass the participant to the thank-you page.
* !374 Add tests for the comms preference submission from the thank-you page.

## 3.8.5 (2026-11-24)

**Requires CiviCRM 6.19 or later** (was 6.12).

* !370 Comms preferences on event and contribution thank-you pages: a missing contact or failed checksum now returns a fixed error message, which is shown on the thank-you page.
* !370 Run civix upgrade (26.10.3).
* !370 Add phpunit configuration and GitLab CI (lint, phpunit, security and legacy scans).
* !368 Remove redundant `require_once` of CRM classes.
* !371 Fix coding standards and replace deprecated core calls (`CRM_Core_Error::fatal()`, `$_nullArray`/`$_nullObject`, `cj()`).
* Release notes moved from the README to the documentation.

## 3.8.4 (2026-10-28)

Fixes compatibility with CiviCRM 6.19.3.

* !369 Declare the AJAX routes.
* !367 Clean up references to deprecated `$_nullObject`.
* !366 Convert to PHP short array syntax.

## 3.8.3 (2026-06-11)

* Remove the `scan-classes` mixin and the legacycustomsearches dependency for now: they caused crashes when legacycustomsearches was not installed.

## 3.8.2 (2026-06-11)

**Requires CiviCRM 6.12 or later.**

* !365 Use the `CONTAINS` operator to match `target_contact_id` in the SLA activity lookup (gdpr#355).
* !359 Fix mismatched channels and translation on the communication preferences page.
* !364 Fix concatenated variables in `ts()`.
* !363 Replace reference to deprecated exception class.
* !362 Remove calls to deprecated `CRM_Utils_Array::value`.
* !361 Ensure HTML attributes are escaped in templates.
* !360 Add role and aria-hidden to FontAwesome icons.

## 3.8.1 (2025-07-07)

* Fixes for tokens (avoiding breakage as legacy functions removed from core), upgrades to token processor.
* Fix for logging database name requiring back-ticks.
* !353 Option to create single or multiple activities when tracking exports.

## 3.8.0 (2025-02-18)

**Requires CiviCRM 5.81 or later.** Tested on CiviCRM 6.0 and Smarty 5.

* !355 Fix display on the administration of Contribution Pages on CiviCRM 5.80+ by @ayduns
* !356 Fix Custom Searches warnings on CiviCRM 5.61+ by @bgm
* !354 Fix Remove limit of 25 groups on communications preferences by @JonGold

## 3.7 (2024-09-06)

* !350 Smarty 5 compatibility: remove the `ucwords` modifier.
* !351 Remove legacy code.
* !347 Improve performance of the last acceptance check on contact load.
* !349 Fix warnings: undefined array key in the tabset definition, and remove call to deprecated `CRM_Custom_Form_CustomData::setGroupTree()`.
* !348 Entity checkbox text, and add extension scope to template.
* Run civix upgrade.

## 3.6 (2024-06-17)

**Requires CiviCRM 5.69 or later.**

* Fix multiple php8 and smarty3 warnings/notices/errors.
* Fix deprecated warning on alterAnonymizeContactParams hook and add docs.
* Use non-deprecated form of permission definition.
* Fix the terms and conditions checkbox on event page.
* Fix the use of checkbox field.
* Run civix upgrade.
* Bump postcss, stylelint, stylelint-config-sass-guidelines, stylelint-order and stylelint-scss.
* Fixed fatal error when the array is blank.

## 3.5 (2024-03-04)

* Address history link is not visible with Contact Summary layout extension.
* Custom search Group Subscription: fix search relative dates.
* Fixes for PHP warning when empty arrays.
* Remove language and trailing slash from data policy file URL.
* Fix 'Update Comms Prefs' on Civi 5.60+.
* Fix api call syntax in Utils deleteActivities.
* `E::ts('GDPR Forget')` search task.

## 3.4 (2021-11-05)

More options for 'Export' functionality in GDPR tab:

* Relationships, GA & GRPR as export options.
* Exclude bulk email activities during export.

## 3.3 (2021-10-24)

* WP Shortcode.
* Fixes in documentation & call to reconcile modules #295.
* Set subject on 'Update Communication Preferences' based on source form.
* Convert to use API4 for creating the activity.
* Add GDPR configuration to Administer menu.
* PHP notice and deprecation fixes.
* Fix template syntax error on dashboard.

## 3.2

README updated for failed 3.2 release.

## 3.1 (2021-02-26)

* Export option in GDPR tab (#85). You can export contact, activities, contributions, memberships, participant & case records of the contact, in CSV or PDF format. Rebuild the menu if you are upgrading from previous versions.
* Action to anonymize contacts in bulk.

## 3.0

* Value for 'is_deceased' of the contact is left unchanged while a contact is being anonymized #235.
* Check for the existence of the selected profile #231.
* Fix for the Event Registration form #211.

## 2.9 (2020-03-24)

* Setting to choose whether exports should be tracked (off by default).

## 2.8 (2019-12-20)

* Save information that data was exported #157.
* Various fixes.

## 2.7 (2018-12-14)

* Data Policy/T&C web page link instead of uploaded file #97.
* Capture T&C condition field for new contacts #123.
* Fatal Error making contribution after redirect #118.
* Anon overwriting current user #121, inherit profile's duplicate match option #127.
* Comms prefs in contributions and events #129.
* Update all privacy options during 'Forget Me' process #132, #133.
* Forget me should clean out selected custom groups #146.
* Translation updates.
* What to do with email in case of Forget me action #145.
* Allow "Forget Me" to optionally delete some activity types #13.
* Add missing data check and means to fix it #167.
* Default terms and condition text #172, #165.
* Navigation Menu item for multi domain #183.

## 2.6 (2018-05-24)

Issues:

* 'Forget contact' permission in contact GDPR tab required 'administer GDPR' permission #114.
* Extra div tags on event and contribution pages #104.
* Notice and empty "search" on dashboard #100.
* Bad redirect after filling in communication preferences form #99.
* Missing translations #110.

Features:

* Allow Forget Me to optionally delete some activity types.
* Make address history button optional #108.
* GDPR & Captcha #103.

## 2.5 (2018-05-14)

* Fix to the info.xml missed in 2.4.
* Fix to the tokens being lost for all contact information.
* Backward compatibility changes to the Activity API call.

## 2.4

* Confirm Payment button locks when terms not checked #84.
* Incorrect Data Policy file path stored in GDPR settings #80.
* Missing T&C tab on Contributions in 4.6 #78.
* Some tokens not working when this extension is enabled #73.

## 2.3 (2018-04-19)

* Navigation from Dashboard to settings page requires administer CiviCRM permission #64.
* Fatal error when event registered #62.
* Contact GDPR Tab to only display public group history #61.
* Data policy text/label changes not reflected on the comms preferences page #59.
* Communications Preferences Settings Preview link not working #58.
* Actions dropdown disabled with selected record only #56.

## 2.2 (2018-04-17)

* Bulk Email Token fix: old tokens only worked with single emails. Introduce two new bulk email tokens.
* Documentation updates.
* Rename DPO contact reference #44.
* WordPress front end URL for comms preferences #50.
* Only show active profiles on the comms preferences configuration page.
* CiviCRM 4.6 IM call conditioned.

## 2.1 (2018-04-12)

New features:

* Contribution page Terms and Conditions.
* Email DPO on Forget Me action.
* 4.6 compatibility: Forget me will not clear IM in 4.6 installs.
* Display last communication preference submission on contact summary.
* Create activity on Forget Me action.
* Multi-lingual features.
* Permissions on certain actions.
* Various fixes.

If an upgrade to 2.1 was left half-completed (#31): make sure you are on the latest release, run the sql file, then run the upgrade again.

## 2.0 (2018-03-28)

First beta release for CiviCRM.

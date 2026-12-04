# GDPR #


### Overview ###

Extension to support General Data Protection Regulation

### Installation ###

* Install the extension manually in CiviCRM. More details [here](https://docs.civicrm.org/sysadmin/en/latest/customize/extensions/#installing-a-new-extension) about installing extensions in CiviCRM.
* Fill in GDPR settings (Navigate to Contacts >> GDPR Dashboard or navigate to civicrm/gdpr/settings)

### Usage ###

* A new tab 'GDPR' in contact summary will display group subscription log for the contact, as well as the last time they accepted the site Data Policy and updated their Communications Preferences.
* 'Forget Me' button in GDPR tab, which performs the below action.
  * Anonymize/Update contact's last name based on GDPR settings.
  * Delete contact's email/address/phone/IM/website.
  * Cancel all active memberships and update to 'GDPR Cancelled' status using staus override.
* 'Export' button in GDPR tab.
  * You can export contact, activities, contributions, memberships, particpant & case records of the contact.
  * You can export in CSV or PDF format.
  * Highly recommended to install wkhtmltopdf if you are exporting the data in PDF format, as wkhtmltopdf provides better performance than dompdf.
* Custom search 'Search Group Subscription by Date Range' which can be accessed from GDPR Dashboard.
* Access list of contacts who have not had any activity for a set period of days from GDPR Dashboard and perform action on the contacts. This will help to get a list of contacts who did not have a particular set of activities and can be deleted from GDPR Dashboard by clicking on numaric value of "No of contacts".
* Sitewide Data Policy acceptance can be configured from within GDPR Settings.
* Event settings have a new tab to set Terms and Conditions which are added to the registration form.
* A Communications Preferences page at civicrm/gdpr/comms-prefs/update allows contacts to update their channels and group subscriptions. The settings for this can be reached from the GDPR Dashboard. There are tokens and an action link available to generate personalized links (with checksum) to the Communications Preferences page.

### Wordpress Shortcode ###

[civicrm component="gdpr" hijack="0" action="update-preferences"]

NOTE: Specify hijack option (hijack="1") to replace all other content on that page rather than being displayed inline.

### Documentation ###

View the [GDPR
documentation](https://docs.civicrm.org/gdpr/en/latest/) at
https://docs.civicrm.org/.

### Support ###

support (at) vedaconsulting.co.uk

### Release Notes ###

See [docs/releasenotes.md](docs/releasenotes.md).

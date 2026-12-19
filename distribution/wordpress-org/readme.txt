=== Advanced Divi Forms ===
Tags: divi, contact form, email template, submissions, excel
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage your Divi 5 contact forms, save responses when you choose, and customize the emails sent to your team and visitors.

== Description ==

Keep the contact forms you built in Divi. Advanced Divi Forms adds a WordPress inbox and reusable HTML emails to the native Contact Form module. You can use templates without saving a copy of the submission.

**Requires the commercial Divi theme, version 5.16 or later, from Elegant Themes.** Divi is not included. This independent extension is not affiliated with or endorsed by Elegant Themes.

* Find forms by source page. Removed forms move to the archive without losing their saved answers.
* Turn storage on for individual forms. Search answers, mark them as read and add private notes.
* Export selected answers, filtered results or a whole form as an Excel spreadsheet (.xlsx).
* Replace the notification subject and message without changing Divi's recipients. Optionally send a separate confirmation to the visitor after a successful send.
* Preview templates with sample data. Insert field values such as `{{fields.name}}` or a table using `{{form.summary}}`.
* Use English or German on single sites and multisite networks.

**Privacy**

Storage and scheduled deletion are off by default. If you enable storage, validated form values and field labels are stored in the site's database. The plugin does not add visitor IP addresses or browser details. Email delivery uses the site's existing mail configuration. Restrict access to answers, set your own retention period and update your privacy notice before you start collecting data.

WordPress personal data export and erasure are supported. An email match alone is not proof of identity. Enable manual review for sensitive forms under the form's privacy settings. Manual review does not stop scheduled deletion.

== Installation ==

1. Activate Divi 5.16 or later. Install and activate Advanced Divi Forms under Plugins.
2. Open Forms to discover existing contact forms. Save the source page in Divi if a form is missing a persistent module ID.
3. Publish a template under Forms → Mail Templates. Reload the Visual Builder.
4. In the Contact Form module, open Content → Email: Notification. Set the recipient address and select a template. Configure visitor replies under Email: Visitor confirmation.
5. To keep answers, enable Save Submissions under Form submissions. Save the page and send a test entry.

== Frequently Asked Questions ==

= Does the notification template send an extra email? =

No. It replaces Divi's existing notification. Only the optional visitor confirmation adds another message. Divi still handles validation, spam protection and recipient selection.

= Where did Message Pattern go? =

Choosing a notification template hides it. Choose Use Divi email to restore the original pattern. The saved text is not erased.

= What if a visitor does not receive a confirmation? =

Check the field ID. It defaults to `email` and must identify a valid Email field. Confirmations are sent only when the first message was accepted for sending. Acceptance does not guarantee inbox delivery.

= What happens when I uninstall? =

Deactivation keeps the data. Uninstall removes configuration and scheduled cleanup but keeps forms, answers and templates by default. Define `ADF_DELETE_ALL_DATA_ON_UNINSTALL` as `true` in wp-config.php before uninstalling only if you want to permanently delete that content too.

== Screenshots ==

1. Browse forms, source pages and submission counts.
2. Find an answer, change its status or export a selection.
3. Read a submission with the original field labels and values.

== Changelog ==

= 1.0.0 =
* First directory release with per-form storage, a searchable inbox, HTML notifications, visitor confirmations, privacy tools and Excel export.

== Upgrade Notice ==

= 1.0.0 =
Use one distribution channel at a time. Back up your site before switching from a manually installed edition.

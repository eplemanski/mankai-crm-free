WordPress Default Email Templates (Styled)

Map these files to event keys in the plugin Email Events page:

1) wp-new-user-admin-notification.txt
   event key: wp_new_user_notification_email_admin

2) wp-new-user-welcome.txt
   event key: wp_new_user_notification_email

3) wp-password-reset-request.txt
   event key: wp_retrieve_password

4) wp-password-changed-notice.txt
   event key: wp_password_change_email

5) wp-email-changed-notice.txt
   event key: wp_email_change_email

Notes:
- All templates use a single-column layout to prevent split-column rendering issues.
- Footer line is: Questions: {{support_email}}
- Designed for raw HTML paste into the portal email editor.

JetForm email templates created for these forms:
- intake-form.json
- client-support-request.json
- payment-form.json

Template files:
1) intake-client-email.txt
   Suggested subject: I received your request!
   Mail To: form (uses %email%)

2) intake-admin-email.txt
   Suggested subject: New request!
   Mail To: custom (your studio support address)

3) support-request-client-email.txt
   Suggested subject: [Portal Support] %subject%
   Mail To: form (uses %email%)

4) support-request-admin-email.txt
   Suggested subject: [Portal Support][Admin] %subject%
   Mail To: custom (your studio support address)

5) payment-client-email.txt
   Suggested subject: Payment received for project %project_id%
   Trigger: GATEWAY.SUCCESS
   NOTE: payment-form.json has no %email% field.
   To send this to a client, either:
   - set Mail To to a reliable user email source in your JetForm setup, or
   - add a hidden email field to the payment form and use Mail To: form.

All templates are HTML and use JetForm macros in %field_name% format.
Formatting is compatible with disable_format=true.
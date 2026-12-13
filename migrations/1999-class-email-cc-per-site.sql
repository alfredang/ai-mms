-- 1999: CC list of the two non-WSQ class email templates, per site (user request 2026-12-14).
--   SG: danny@tertiaryinfotech.com, angch@tertiaryinfotech.com
--   MY: saeid@tertiarycourses.com.my
--   GH: siraj@tertiarycourses.com.gh
-- Migration 1998 seeded danny@ on every site. Peer-safe: only replaces the seeded value,
-- so a CC a site admin has since edited on the template page is kept.
-- Plain UPDATE ... WHERE @mms_instance (no PREPARE), a no-op on any other instance.

UPDATE core_email_template
   SET cc_emails = 'danny@tertiaryinfotech.com, angch@tertiaryinfotech.com', modified_at = NOW()
 WHERE @mms_instance = 'SG'
   AND template_code IN ('Non-WSQ Final Class Confirmation (7 days before)', 'Non-WSQ Welcome to LMS (3 days before)')
   AND cc_emails = 'danny@tertiaryinfotech.com';

UPDATE core_email_template
   SET cc_emails = 'saeid@tertiarycourses.com.my', modified_at = NOW()
 WHERE @mms_instance = 'MY'
   AND template_code IN ('Non-WSQ Final Class Confirmation (7 days before)', 'Non-WSQ Welcome to LMS (3 days before)')
   AND cc_emails = 'danny@tertiaryinfotech.com';

UPDATE core_email_template
   SET cc_emails = 'siraj@tertiarycourses.com.gh', modified_at = NOW()
 WHERE @mms_instance = 'GH'
   AND template_code IN ('Non-WSQ Final Class Confirmation (7 days before)', 'Non-WSQ Welcome to LMS (3 days before)')
   AND cc_emails = 'danny@tertiaryinfotech.com';

-- 2040: the footer "Training Grant and Subsidy" menu opens the new internal SWDA forms (user request 2026-12-21,
-- MMD_SwdaForm): "SWDA Company Form" -> /swda-company-form/ (was the WSQ guide's #swda-forms step) and a new
-- "SWDA Personal Form" -> /swda-personal-form/ under it. The WSQ guide's SWDA form step links both forms.
-- SG only; exact-text REPLACE, so an edited copy is left alone.

UPDATE cms_block
   SET content = REPLACE(content,
       '<li><a href="{{store url=''''}}how-to-register-wsq-course.html#swda-forms" title="SWDA Company Form for Company-Sponsored WSQ Courses">SWDA Company Form (Company-Sponsored)</a></li>',
       CONCAT('<li><a href="{{store url=''''}}swda-company-form/" title="SWDA Company Form for company-sponsored WSQ and CASL courses">SWDA Company Form</a></li>\r\n',
              '<li><a href="{{store url=''''}}swda-personal-form/" title="SWDA Personal Form for self-sponsored WSQ and CASL courses">SWDA Personal Form</a></li>')),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND content LIKE '%how-to-register-wsq-course.html#swda-forms%';

UPDATE cms_page
   SET content = REPLACE(content,
       'we email you the <strong>SWDA Personal Form</strong>, already filled in. Fill up the form before the class starts.</p>',
       'we email you the <strong>SWDA Personal Form</strong>, already filled in. Fill up the form before the class starts. You can also fill up the <a href="{{store url=''''}}swda-company-form/">SWDA Company Form</a> or the <a href="{{store url=''''}}swda-personal-form/">SWDA Personal Form</a> on our site.</p>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'how-to-register-wsq-course.html'
   AND content LIKE '%already filled in. Fill up the form before the class starts.</p>%';

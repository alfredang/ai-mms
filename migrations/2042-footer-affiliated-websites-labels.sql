-- 2042: footer "Our Affiliated Website" -> "Our Affiliated Websites", and "Tertiary Workplace Learner" ->
-- "Tertiary Workplace Learning" (the site's own name) (user request 2026-12-21, after 2040).
-- SG only. Exact-string REPLACE, so each runs once and leaves the rest of the block alone.

UPDATE cms_block
   SET content = REPLACE(REPLACE(content,
       '<h6 class="block-title heading">Our Affiliated Website</h6>',
       '<h6 class="block-title heading">Our Affiliated Websites</h6>'),
       '>Tertiary Workplace Learner</a>',
       '>Tertiary Workplace Learning</a>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND (content LIKE '%<h6 class="block-title heading">Our Affiliated Website</h6>%'
        OR content LIKE '%>Tertiary Workplace Learner</a>%');

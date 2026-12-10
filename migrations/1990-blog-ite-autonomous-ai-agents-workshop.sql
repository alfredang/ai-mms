-- Publish the 8-9 December 2026 ITE staff workshop recap on the Singapore storefront.
START TRANSACTION;
SET @ite_blog_slug := 'ite-staff-autonomous-ai-agents-workshop';
SET @ite_blog_sku := 'TGS-2024043854';
SET @ite_blog_post_is_new := (@mms_instance = 'SG')
    AND EXISTS (SELECT 1 FROM `catalog_product_entity` WHERE `sku` = @ite_blog_sku)
    AND NOT EXISTS (SELECT 1 FROM `mmd_blog_post` WHERE `url_key` = @ite_blog_slug);

INSERT INTO `mmd_blog_post` (
    `title`, `url_key`, `excerpt`, `content`, `hero_image_url`, `author`,
    `status`, `published_at`, `related_skus`, `linkedin_urn`, `facebook_post_id`,
    `meta_title`, `meta_description`, `meta_keywords`, `likes`, `created_at`, `updated_at`
)
SELECT
    'ITE Staff Explore Autonomous AI Agents',
    @ite_blog_slug,
    'Dr. Alfred Ang led eight ITE staff through a hands-on WSQ AI agents workshop. Try the multi-agent lab and see who can claim a free AI subscription.',
    '<p>On <strong>8 and 9 December 2026</strong>, <strong>Dr. Alfred Ang</strong> led eight Institute of Technical Education (ITE) staff through <strong>Build a Human&ndash;AI Workforce with Autonomous AI Agents</strong>, a two-day WSQ course from Tertiary Infotech Academy.</p>
<p>The workshop explored how to break a job into steps, assign each step to an AI agent and decide where a person needs to review the result. In a presentation workflow, for example, one agent can outline the story, another can draft the slides, and a staff member can check the facts and approve the finished deck.</p>

<figure style="max-width:960px;margin:24px auto;text-align:center;">
<img src="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/20261211-ite-autonomous-ai-agents-class-99840fe93797eec3.jpg" width="1600" height="900" loading="lazy" decoding="async" alt="Dr. Alfred Ang and ITE staff pose for a group photo in front of the Human-AI Workforce course slide." style="display:block;width:100%;height:auto;border-radius:10px;">
<figcaption style="margin-top:8px;">Dr. Alfred Ang with ITE staff during the December 2026 workshop.</figcaption>
</figure>

<h2>What one participant took away</h2>
<blockquote><p>&ldquo;I really enjoyed the practical, hands-on labs. It was valuable to learn how autonomous AI agents can work together on real tasks, including building websites, creating presentations, supporting social media, and producing videos. The course gave me practical ideas I can apply to real work.&rdquo;</p></blockquote>
<p>&mdash; Course participant</p>

<h2>Try the interactive multi-agent lab</h2>
<p>Pick a social media team, a customer support team or an animation studio. Give the coordinator a task and watch it brief specialist agents, route their work and hand the result back to you for approval. You can approve it, ask for changes or reject it. <strong>Choose Demo mode to try it in your browser without an API key.</strong></p>
<p>In the support simulator, try a refund request and watch how the coordinator involves only the specialists it needs. Follow the policy check and see when the workflow hands the decision to a person.</p>
<p><a href="https://tertiarycourses.github.io/TGS-2024043854-Build-a-Human-AI-Workforce-ITE/simulators/" style="display:inline-block;padding:12px 18px;border:1px solid #126449;border-radius:6px;color:#126449;font-weight:700;text-decoration:none;">Play the multi-agent lab &rarr;</a></p>

<h2>Get a free six-month AI subscription after completing the course</h2>
<p>Eligible <strong>Singapore Citizens aged 18 and above</strong> can redeem <strong>one free six-month subscription</strong> to an approved AI tool after completing an eligible course that ends on or after 16 September 2026. You have 60 days from the redemption email to submit your request. <a href="https://www.myskillsfuture.gov.sg/content/portal/en/career-resources/career-resources/education-career-personal-development/redeem-ai-subscription.html">Check the official redemption steps and participating tools.</a></p>

<h2>Train with Dr. Alfred Ang or enquire about a staff workshop</h2>
<p>The <strong>WSQ Build a Human&ndash;AI Workforce with Autonomous AI Agents</strong> course (TGS-2024043854) covers building a single agent with Hermes and coordinating a team of agents with human oversight. Visit the course page for upcoming dates and registration. For an on-site staff workshop, select <strong>Corporate Training at Company Premise</strong> when registering your interest.</p>
<p><a href="https://www.tertiarycourses.com.sg/wsq-build-a-human-ai-workforce-with-autonomous-ai-agents.html" style="display:inline-block;padding:12px 18px;border-radius:6px;background:#126449;color:#fff;font-weight:700;text-decoration:none;">View course dates and register &rarr;</a></p>',
    'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/auto-20261211-ite-autonomous-ai-agents-ca0d0aef4e75be43.png',
    'Tertiary Infotech Academy',
    1,
    UTC_TIMESTAMP(),
    @ite_blog_sku,
    'manual-skip',
    'manual-skip',
    'ITE Staff Explore Autonomous AI Agents | WSQ Workshop',
    'See how eight ITE staff explored AI agents with Dr. Alfred Ang. Try the multi-agent lab and check eligibility for a free six-month AI subscription.',
    'autonomous AI agents, human AI workforce, multi-agent lab, ITE staff training, WSQ AI course, free AI subscription',
    100 + MOD(CRC32(@ite_blog_slug), 101),
    UTC_TIMESTAMP(),
    UTC_TIMESTAMP()
WHERE @ite_blog_post_is_new;

INSERT IGNORE INTO `mmd_blog_post_tag` (`post_id`, `tag_id`)
SELECT p.`post_id`, t.`tag_id`
FROM `mmd_blog_post` p
JOIN `tag` t ON t.`name` IN ('AI Agents', 'Free AI Subscription', 'Multi-Agent AI', 'WSQ') AND t.`status` = 1
WHERE @ite_blog_post_is_new AND p.`url_key` = @ite_blog_slug AND p.`related_skus` = @ite_blog_sku;

COMMIT;

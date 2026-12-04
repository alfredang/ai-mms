-- 1975: Related Articles by URL — link any article (e.g. a post on another
-- partner site's blog) to a course.
--
-- mmd_blog_post_product (1181) can only link posts in THIS site's own blog.
-- mmd_course_article_link holds articles added by URL in Edit Course ->
-- Related Articles -> "Add article link": the save reads the page's headline
-- and og:image once and stores them, so the course page renders the same
-- thumbnail card without fetching anything at request time.
--
-- Seed: the Malaysia blog post "How Sumitomo Electric Built a RAG Chatbot with
-- n8n" on course C978 (Build a RAG Chatbot with n8n).
--   * MY has the post in its own blog -> link it through mmd_blog_post_product.
--   * SG and GH do not -> add it as an article link to the MY URL.
-- Partner-safe without an instance guard: keyed on SKU C978 + the post's
-- url_key, so it no-ops where the course is missing. Idempotent (INSERT IGNORE
-- + unique keys).

CREATE TABLE IF NOT EXISTS `mmd_course_article_link` (
    `link_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `product_id` INT UNSIGNED NOT NULL,
    `url`        VARCHAR(500) NOT NULL,
    `title`      VARCHAR(255) NOT NULL,
    `image_url`  VARCHAR(500) NULL,
    `position`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`link_id`),
    UNIQUE KEY `UNQ_MMD_COURSE_ARTICLE_LINK` (`product_id`, `url`(191)),
    KEY `IDX_MMD_COURSE_ARTICLE_LINK_PRODUCT` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `mmd_blog_post_product` (`post_id`, `product_id`) SELECT p.`post_id`, e.`entity_id` FROM `mmd_blog_post` p JOIN `catalog_product_entity` e ON e.`sku` = 'C978' WHERE p.`url_key` = 'sumitomo-builds-rag-chatbots-with-n8n';

INSERT IGNORE INTO `mmd_course_article_link` (`product_id`, `url`, `title`, `image_url`, `position`) SELECT e.`entity_id`, 'https://www.tertiarycourses.com.my/blog/sumitomo-builds-rag-chatbots-with-n8n', 'How Sumitomo Electric Built a RAG Chatbot with n8n', 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/auto-my-sumitomo-n8n-20261203-5c5d2b7335b8b52326b8.png', 0 FROM `catalog_product_entity` e WHERE e.`sku` = 'C978' AND NOT EXISTS (SELECT 1 FROM `mmd_blog_post` p WHERE p.`url_key` = 'sumitomo-builds-rag-chatbots-with-n8n');

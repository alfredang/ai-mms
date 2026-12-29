-- 2052: Testimonials workflow (user request 2026-12-29): a good review with a meaningful comment is
-- added to the storefront testimonials by itself (review.is_featured, homepage and /testimonials).
-- One row per review the workflow has decided on, so each review is read once and a review staff
-- took off the testimonials is never added again. Code: app/code/local/MMD/Reviews/Model/Testimonials.php.
-- Schema only, no content: safe on every site (SG, MY, GH).
--
-- verdict: added | not_added | removed (by staff). checked_at is UTC.

CREATE TABLE IF NOT EXISTS `mmd_review_testimonial` (
    `review_id`  BIGINT UNSIGNED NOT NULL,
    `verdict`    VARCHAR(12)  NOT NULL,
    `reason`     VARCHAR(255) NOT NULL DEFAULT '',
    `checked_at` DATETIME     NOT NULL,
    PRIMARY KEY (`review_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;

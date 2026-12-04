---
type: feedback
---

# Storefront funding validity

Singapore TGS course pages display the support period already synchronized from
TMS into `mmd_course_availability.support_from/support_to`. This is the same
period used by `MMD_Courses_Helper_Data::isFundingExpired()`. A valid synchronized
end date takes priority over old `funding_validity` CMS text and catalogue
`news_from_date/news_to_date` values. If only the end date is known, the card says
"valid until" without inventing a start date.

Without a usable synchronized end date, the existing CMS override and catalogue
date fallback remain. Other countries and non-TGS courses retain their existing
rendering. The availability endpoint already invalidates the affected product's
cache after each push; no new schedule, catalogue write, API field or migration
is required.

Regression: TGS-2024049183 had a synchronized end date of 2028-09-19 while the
storefront still rendered its old 2026-09-19 catalogue date. Verify with:

```sh
php scripts/tests/storefront-funding-validity.php
```

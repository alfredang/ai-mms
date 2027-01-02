<?php
/**
 * Persists the `is_featured` flag posted by the admin review edit form.
 *
 * Mage_Review_Model_Resource_Review only writes the columns it knows about,
 * so the flag would silently vanish on save. Rather than rewrite the stock
 * review resource (which every review save in the app goes through), write
 * the single column here on `review_save_after`.
 */
class MMD_Reviews_Model_Observer
{
    /**
     * The review tables are utf8mb3: MySQL drops everything from the first emoji on. Take the emoji out
     * so the words after it are kept (review 25168, 2026-12-31). Every way a review is saved passes here.
     */
    public function keepTextAfterEmoji(Varien_Event_Observer $observer)
    {
        $review = $observer->getEvent()->getObject();
        foreach (array('title', 'detail', 'nickname') as $field) {
            $text = (string) $review->getData($field);
            if (!preg_match('/[\x{10000}-\x{10FFFF}]/u', $text)) continue;
            $text = preg_replace('/[\x{10000}-\x{10FFFF}\x{200D}\x{FE0F}]+/u', ' ', $text);
            $review->setData($field, trim(preg_replace('/ {2,}| +(?=[\r\n])/', ' ', $text)));
        }
        return $this;
    }

    /**
     * @param Varien_Event_Observer $observer
     * @return $this
     */
    public function saveFeaturedFlag(Varien_Event_Observer $observer)
    {
        /** @var Mage_Review_Model_Review $review */
        $review = $observer->getEvent()->getObject();
        if (!$review instanceof Mage_Review_Model_Review || !$review->getId()) {
            return $this;
        }

        // Only act when the form actually carried the field — a storefront
        // review submit or a programmatic save must not clear the flag.
        if (!$review->hasData('is_featured')) {
            return $this;
        }

        $model = Mage::getModel('mmd_reviews/testimonials');
        $flag  = (bool) $review->getData('is_featured');
        $model->setFeatured(array($review->getId()), $flag);
        if ($flag && Mage::app()->getStore()->isAdmin() && $model->belowRule(array($review->getId()))) {
            Mage::getSingleton('adminhtml/session')->addNotice(
                Mage::helper('review')->__('Not featured: a testimonial needs 5 stars in every rating and a comment of more than 10 words.')
            );
        }

        return $this;
    }
}

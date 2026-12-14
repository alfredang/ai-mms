<?php
/**
 * Public holidays shown on the Admin, Trainer and Learner Calendars
 * (user request, 2026-12-14). Port of ai-lms-tms lib/calendar/publicHolidays.ts;
 * keep the two in step.
 *
 * Keyed by the site's default country (general/country/default): each partner
 * site runs its own DB, so SG shows Singapore's holidays and MY / GH show their
 * own once a list is added here. A country with no list shows none (never
 * another country's).
 *
 * SG source: Ministry of Manpower,
 * https://www.mom.gov.sg/employment-practices/public-holidays (2025-2027 checked
 * 2026-12-14). A holiday on a Sunday makes the Monday after a holiday too, listed
 * with observed = true. MOM publishes the next year's list around mid-year: add
 * it here then.
 */
class MMD_RoleManager_Helper_PublicHolidays extends Mage_Core_Helper_Abstract
{
    protected $_holidays = array(
        'SG' => array(
            // 2025
            array('date' => '2025-01-01', 'name' => "New Year's Day"),
            array('date' => '2025-01-29', 'name' => 'Chinese New Year'),
            array('date' => '2025-01-30', 'name' => 'Chinese New Year'),
            array('date' => '2025-03-31', 'name' => 'Hari Raya Puasa'),
            array('date' => '2025-04-18', 'name' => 'Good Friday'),
            array('date' => '2025-05-01', 'name' => 'Labour Day'),
            array('date' => '2025-05-03', 'name' => 'Polling Day'),
            array('date' => '2025-05-12', 'name' => 'Vesak Day'),
            array('date' => '2025-06-07', 'name' => 'Hari Raya Haji'),
            array('date' => '2025-08-09', 'name' => 'National Day'),
            array('date' => '2025-10-20', 'name' => 'Deepavali'),
            array('date' => '2025-12-25', 'name' => 'Christmas Day'),
            // 2026
            array('date' => '2026-01-01', 'name' => "New Year's Day"),
            array('date' => '2026-02-17', 'name' => 'Chinese New Year'),
            array('date' => '2026-02-18', 'name' => 'Chinese New Year'),
            array('date' => '2026-03-21', 'name' => 'Hari Raya Puasa'),
            array('date' => '2026-04-03', 'name' => 'Good Friday'),
            array('date' => '2026-05-01', 'name' => 'Labour Day'),
            array('date' => '2026-05-27', 'name' => 'Hari Raya Haji'),
            array('date' => '2026-05-31', 'name' => 'Vesak Day'),
            array('date' => '2026-06-01', 'name' => 'Vesak Day', 'observed' => true),
            array('date' => '2026-08-09', 'name' => 'National Day'),
            array('date' => '2026-08-10', 'name' => 'National Day', 'observed' => true),
            array('date' => '2026-11-08', 'name' => 'Deepavali'),
            array('date' => '2026-11-09', 'name' => 'Deepavali', 'observed' => true),
            array('date' => '2026-12-25', 'name' => 'Christmas Day'),
            // 2027
            array('date' => '2027-01-01', 'name' => "New Year's Day"),
            array('date' => '2027-02-06', 'name' => 'Chinese New Year'),
            array('date' => '2027-02-07', 'name' => 'Chinese New Year'),
            array('date' => '2027-02-08', 'name' => 'Chinese New Year', 'observed' => true),
            array('date' => '2027-03-10', 'name' => 'Hari Raya Puasa'),
            array('date' => '2027-03-26', 'name' => 'Good Friday'),
            array('date' => '2027-05-01', 'name' => 'Labour Day'),
            array('date' => '2027-05-17', 'name' => 'Hari Raya Haji'),
            array('date' => '2027-05-20', 'name' => 'Vesak Day'),
            array('date' => '2027-08-09', 'name' => 'National Day'),
            array('date' => '2027-10-28', 'name' => 'Deepavali'),
            array('date' => '2027-12-25', 'name' => 'Christmas Day'),
        ),
    );

    /** @return array[] each array('date' => 'Y-m-d', 'name' => string, 'observed' => bool?) */
    public function forCountry($country)
    {
        $country = strtoupper(trim((string) $country));
        return isset($this->_holidays[$country]) ? $this->_holidays[$country] : array();
    }
}

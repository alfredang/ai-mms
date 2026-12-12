<?php
/**
 * Class-schedule date generator.
 *
 * Builds the "Course Date" values of a schedule template from its slot code
 * (A01-A20, B01-B21, C01-C04, D01-D04, E01-E04). WSQ "(SG) WSQ-A01" and
 * non-WSQ "A01" share the code, so they get identical dates.
 *
 * Rule (user rule 2026-12-12):
 *   - The letter is the day count (A=1 ... E=5); the digits are the slot.
 *   - "Nth week" means the Nth occurrence of that weekday in the month, so every
 *     slot runs in every month. A01 = 1st Mon, A02 = 1st Tue ... A05 = 1st Fri,
 *     A06 = 2nd Mon ... A20 = 4th Fri.
 *   - Every month: one weekday run + one weekend run. A (1-day) slots also get
 *     one evening run over 2 evenings (the course weekday and the next evening;
 *     Friday slots run Thu + Fri evenings).
 *   - The weekend run keeps the house slot pattern: 1st-week slots run on the
 *     3rd weekend, 2nd-week on the 4th, 3rd-week on the 1st, 4th-week on the 2nd.
 *
 * The old generator (a port of the Google Apps Script) used calendar-row weeks,
 * so "Mon of week 1" existed only in months starting on a Monday: A01 had no
 * weekday run in most months and two in others.
 *
 * Label formats (unchanged, parsed by CourseRunEnrolmentService::_parseDate):
 *   A day        "10 Mar 2027 (Wed)"
 *   A evening    "10/11 Mar 2027 Evening (Wed/Thu)"
 *   A weekend    "27 Mar 2027 (Sat)"
 *   B weekday    "1/2 Mar 2027 (Mon/Tue)", "5/8 Mar 2027 (Fri/Mon)"
 *   B weekend    "20/21 Mar 2027 (Sat/Sun)"
 *   C/D/E weekday "1-3 Mar 2027 (Mon-Wed)"
 *   C weekend    "13/20/27 Mar 2027 (Sat)"
 *   D/E weekend  "20/21/27/28 Mar 2027 (Sat/Sun)"
 *
 * Pure logic, no DB access.
 */
class MMD_Adminhtml_Model_Schedule_Generator
{
    /**
     * Slot table. wd = first weekday (1=Mon..5=Fri), k = which occurrence of it,
     * days = weekday class days (Fri 2-day = Fri + Mon), we = weekend pattern:
     * a list of [day, n] = the nth Saturday ('sat') / Sunday ('sun'), or
     * [day, n, offset] for the day before/after it.
     */
    protected $_slots = array(
        // B: 2 days, Sat + Sun of one weekend
        'b1'  => array('wd' => 1, 'k' => 1, 'days' => 2, 'we' => array(array('sat', 3), array('sat', 3, 1))),
        'b3'  => array('wd' => 3, 'k' => 1, 'days' => 2, 'we' => array(array('sat', 3), array('sat', 3, 1))),
        'b5'  => array('wd' => 5, 'k' => 1, 'days' => 2, 'we' => array(array('sat', 3), array('sat', 3, 1))),
        'b7'  => array('wd' => 2, 'k' => 2, 'days' => 2, 'we' => array(array('sat', 4), array('sat', 4, 1))),
        'b9'  => array('wd' => 4, 'k' => 2, 'days' => 2, 'we' => array(array('sat', 4), array('sat', 4, 1))),
        'b11' => array('wd' => 1, 'k' => 3, 'days' => 2, 'we' => array(array('sat', 1), array('sat', 1, 1))),
        'b13' => array('wd' => 3, 'k' => 3, 'days' => 2, 'we' => array(array('sat', 1), array('sat', 1, 1))),
        'b15' => array('wd' => 5, 'k' => 3, 'days' => 2, 'we' => array(array('sat', 1), array('sat', 1, 1))),
        'b17' => array('wd' => 2, 'k' => 4, 'days' => 2, 'we' => array(array('sat', 2), array('sat', 2, 1))),
        'b19' => array('wd' => 4, 'k' => 4, 'days' => 2, 'we' => array(array('sat', 2), array('sat', 2, 1))),
        'b21' => array('wd' => 4, 'k' => 3, 'days' => 2, 'we' => array(array('sat', 1), array('sat', 1, 1))), // hydroponics
        // C: 3 days, one weekend day on three weekends
        'c1'  => array('wd' => 1, 'k' => 1, 'days' => 3, 'we' => array(array('sat', 2), array('sat', 3), array('sat', 4))),
        'c2'  => array('wd' => 1, 'k' => 2, 'days' => 3, 'we' => array(array('sun', 1), array('sun', 2), array('sun', 3))),
        'c3'  => array('wd' => 3, 'k' => 3, 'days' => 3, 'we' => array(array('sat', 1), array('sat', 2), array('sat', 3))),
        'c4'  => array('wd' => 3, 'k' => 4, 'days' => 3, 'we' => array(array('sun', 2), array('sun', 3), array('sun', 4))),
        // D: 4 days, Sat + Sun of two weekends
        'd1'  => array('wd' => 1, 'k' => 1, 'days' => 4, 'we' => array(array('sat', 3), array('sat', 3, 1), array('sat', 4), array('sat', 4, 1))),
        'd2'  => array('wd' => 1, 'k' => 2, 'days' => 4, 'we' => array(array('sat', 3), array('sat', 3, 1), array('sat', 4), array('sat', 4, 1))),
        'd3'  => array('wd' => 2, 'k' => 3, 'days' => 4, 'we' => array(array('sat', 1), array('sat', 1, 1), array('sat', 2), array('sat', 2, 1))),
        'd4'  => array('wd' => 2, 'k' => 4, 'days' => 4, 'we' => array(array('sat', 2), array('sat', 2, 1), array('sat', 3), array('sat', 3, 1))),
        // E: 5 days over four weekends
        'e1'  => array('wd' => 1, 'k' => 1, 'days' => 5, 'we' => array(array('sat', 1), array('sat', 2), array('sat', 2, 1), array('sat', 3), array('sat', 4))),
        'e2'  => array('wd' => 1, 'k' => 2, 'days' => 5, 'we' => array(array('sun', 1), array('sun', 2), array('sun', 3, -1), array('sun', 3), array('sun', 4))),
        'e3'  => array('wd' => 1, 'k' => 3, 'days' => 5, 'we' => array(array('sat', 1), array('sat', 2), array('sat', 3), array('sat', 4), array('sat', 4, 1))),
        'e4'  => array('wd' => 1, 'k' => 4, 'days' => 5, 'we' => array(array('sun', 1, -1), array('sun', 1), array('sun', 2), array('sun', 3), array('sun', 4))),
    );

    /**
     * Generate every slot's dates whose first day falls within [start, end].
     *
     * @param  string|DateTime $start 'Y-m-d' (or DateTime)
     * @param  string|DateTime $end   'Y-m-d' (or DateTime)
     * @return array slotCode (e.g. 'a10') => list of
     *               array('title' => label, 'reg_course' => 'm/d/y'), in date order
     */
    public function generateAll($start, $end)
    {
        $results = array();
        foreach ($this->_codes() as $code) {
            $entries = $this->_generate($code, $start, $end);
            if ($entries) {
                $results[$code] = $entries;
            }
        }
        return $results;
    }

    /**
     * Generate the dates for a single slot code within [start, end].
     *
     * @param  string $code  e.g. 'A10', 'a10', '(SG) WSQ-A01 ...'
     * @return array list of array('title' => ..., 'reg_course' => 'm/d/y')
     */
    public function generateForCode($code, $start, $end)
    {
        $key = $this->normalizeCode($code);
        if (!$this->isKnownCode($key)) {
            return array();
        }
        return $this->_generate($key, $start, $end);
    }

    /**
     * Normalise a slot code / template title to the internal key form
     * ('A01' -> 'a1', 'B03' -> 'b3', '(SG) WSQ-A10 ...' -> 'a10').
     * Returns '' when no A-E + number token is present.
     */
    public function normalizeCode($code)
    {
        if (preg_match('/([A-Ea-e])\s*0*([0-9]+)/', (string) $code, $m)) {
            return strtolower($m[1]) . (int) $m[2];
        }
        return '';
    }

    /**
     * True when the code is a slot this generator fills.
     */
    public function isKnownCode($code)
    {
        return in_array($this->normalizeCode($code), $this->_codes(), true);
    }

    /**
     * Every known slot key: a1..a20 plus the B-E table.
     */
    protected function _codes()
    {
        $codes = array();
        for ($n = 1; $n <= 20; $n++) {
            $codes[] = 'a' . $n;
        }
        return array_merge($codes, array_keys($this->_slots));
    }

    /**
     * One slot's entries for every month that overlaps [start, end].
     */
    protected function _generate($code, $start, $end)
    {
        $from = $this->_toDate($start);
        $to   = $this->_toDate($end);
        if (!$from || !$to || $from > $to) {
            return array();
        }

        $rows  = array();
        $month = new DateTime($from->format('Y-m-01'));
        while ($month <= $to) {
            foreach ($this->_monthEntries($code, $month) as $e) {
                if ($e['first'] >= $from && $e['first'] <= $to) {
                    $rows[] = $e;
                }
            }
            $month->modify('first day of next month');
        }

        // Date order; on the same day the evening row comes first, as before.
        usort($rows, function ($a, $b) {
            if ($a['first'] != $b['first']) {
                return $a['first'] < $b['first'] ? -1 : 1;
            }
            return $b['evening'] - $a['evening'];
        });

        $out = array();
        foreach ($rows as $e) {
            $out[] = array('title' => $e['title'], 'reg_course' => $e['first']->format('m/d/y'));
        }
        return $out;
    }

    /**
     * The runs one slot holds in one calendar month.
     * Each entry: title, first (DateTime of the first class day), evening (0/1).
     */
    protected function _monthEntries($code, DateTime $month)
    {
        $out = array();

        if ($code[0] === 'a') {
            $n   = (int) substr($code, 1);
            $pos = ($n - 1) % 5;                    // 0=Mon .. 4=Fri
            $k   = (int) floor(($n - 1) / 5) + 1;   // 1st..4th occurrence
            $day = $this->_nthWeekday($month, $pos + 1, $k);

            // Evening: the course weekday + the next evening; Friday slots Thu + Fri.
            $evA = clone $day;
            if ($pos === 4) {
                $evA->modify('-1 day');
            }
            $evB = clone $evA;
            $evB->modify('+1 day');
            $out[] = array(
                'title'   => $this->pairLabel($evA, $evB, '/')
                           . ' Evening (' . $evA->format('D') . '/' . $evB->format('D') . ')',
                'first'   => $evA,
                'evening' => 1,
            );
            $out[] = array('title' => $day->format('j M Y (D)'), 'first' => $day, 'evening' => 0);

            // Weekend: Sat for Mon/Wed/Fri slots, Sun for Tue/Thu; 1st-week slots
            // on the 3rd weekend, 2nd on the 4th, 3rd on the 1st, 4th on the 2nd.
            $we = $this->_nthWeekday($month, $pos % 2 === 0 ? 6 : 7, ($k + 1) % 4 + 1);
            $out[] = array('title' => $we->format('j M Y (D)'), 'first' => $we, 'evening' => 0);
            return $out;
        }

        $slot  = $this->_slots[$code];
        $first = $this->_nthWeekday($month, $slot['wd'], $slot['k']);

        // Weekday run.
        if ($slot['days'] === 2) {
            $second = clone $first;
            $second->modify($first->format('N') === '5' ? '+3 day' : '+1 day'); // Fri -> Mon
            $title = $this->pairLabel($first, $second, '/')
                   . ' (' . $first->format('D') . '/' . $second->format('D') . ')';
        } else {
            $last = clone $first;
            $last->modify('+' . ($slot['days'] - 1) . ' day');
            $title = $this->pairLabel($first, $last, '-')
                   . ' (' . $first->format('D') . '-' . $last->format('D') . ')';
        }
        $out[] = array('title' => $title, 'first' => $first, 'evening' => 0);

        // Weekend run: every day inside this month, in date order.
        $days = array();
        foreach ($slot['we'] as $spec) {
            $d = $this->_nthWeekday($month, $spec[0] === 'sat' ? 6 : 7, $spec[1]);
            if (!empty($spec[2])) {
                $d->modify(($spec[2] > 0 ? '+' : '') . $spec[2] . ' day');
            }
            $days[] = $d;
        }
        $days = $this->_keepInMonth($days, $month);
        usort($days, function ($a, $b) { return $a < $b ? -1 : ($a > $b ? 1 : 0); });

        $nums = $dows = array();
        foreach ($days as $d) {
            $nums[] = $d->format('j');
            $dows[$d->format('D')] = true;
        }
        $out[] = array(
            'title'   => implode('/', $nums) . ' ' . $month->format('M Y')
                       . ' (' . (count($dows) > 1 ? 'Sat/Sun' : key($dows)) . ')',
            'first'   => $days[0],
            'evening' => 0,
        );
        return $out;
    }

    /**
     * A weekend day that would spill into the next or previous month (the
     * Saturday before a 1st Sunday that is the 1st, or the Sunday after a 4th
     * Saturday that is the last day of February) is swapped for the same
     * weekday one week inside the month, so the label stays a one-month list
     * the LMS can read and keeps its day count.
     */
    protected function _keepInMonth(array $days, DateTime $month)
    {
        $ym = $month->format('Y-m');
        foreach ($days as $i => $d) {
            if ($d->format('Y-m') === $ym) {
                continue;
            }
            $swap = clone $d;
            $step = ($d < $month) ? '+7 day' : '-7 day';
            do {
                $swap->modify($step);
            } while ($this->_inList($swap, $days));
            $days[$i] = $swap;
        }
        return $days;
    }

    protected function _inList(DateTime $d, array $days)
    {
        foreach ($days as $x) {
            if ($x->format('Y-m-d') === $d->format('Y-m-d')) {
                return true;
            }
        }
        return false;
    }

    /**
     * The $k-th $weekday (1=Mon..7=Sun) of $month's calendar month.
     */
    protected function _nthWeekday(DateTime $month, $weekday, $k)
    {
        $d = new DateTime($month->format('Y-m-01'));
        $shift = ($weekday - (int) $d->format('N') + 7) % 7;
        $d->modify('+' . ($shift + 7 * ($k - 1)) . ' day');
        return $d;
    }

    /**
     * Format a two-date label in a shape the LMS date parser can read back
     * (MMD_RoleManager_Model_CourseRunEnrolmentService::_parseDate).
     *
     * That grammar is narrow, and each case needs a different shape:
     *
     *   same month            "2{$sep}4 Oct 2027"          both the list and range parsers take it
     *   cross-month, "/"      "30 Sep / 1 Oct 2026"        two named days; the cross-month parser is
     *                                                      SLASH-only, the hyphen form is not in the
     *                                                      grammar at all
     *   cross-month, "-"      "28 Sep 2026 - 1 Oct 2026"   a RUN of days. It cannot use the slash
     *                                                      form above - that would say two days are
     *                                                      taught when four are - so it takes the
     *                                                      both-years range shape instead
     *   cross-year, "/"       "30 Dec 2026 / 6 Jan 2027"   two named days, a year on BOTH sides. The
     *                                                      LMS reads a "-" as every day between, so
     *                                                      the hyphen form below refused a 2-day class
     *                                                      as 8 days (TGS-2024043856, 30 Oct 2026)
     *   cross-year, "-"       "31 Dec 2026 - 1 Jan 2027"   a run of days, both years
     *
     * $sep therefore carries meaning, not just punctuation: "/" = these two days,
     * "-" = every day from the first to the last.
     *
     * Always pass real DateTime objects. Deriving the partner day by arithmetic
     * on the day-of-month (`$day - 1`) is what produced the "0/1 Apr 2027"
     * labels found live on the site: it breaks whenever the span crosses a month
     * boundary, and silently gets the month and year wrong even when it doesn't
     * hit zero.
     *
     * Public so MMD_AgentApi's per-class/per-date labelling uses the identical
     * rules - two copies of this logic is exactly how the shapes drifted apart.
     */
    public function pairLabel(DateTime $a, DateTime $b, $sep)
    {
        if ($a->format('M Y') === $b->format('M Y')) {
            return $a->format('j') . $sep . $b->format('j M Y');
        }
        if ($sep === '/' && $a->format('Y') === $b->format('Y')) {
            return $a->format('j M') . ' / ' . $b->format('j M Y');
        }
        if ($sep === '/') {
            return $a->format('j M Y') . ' / ' . $b->format('j M Y');
        }
        return $a->format('j M Y') . ' - ' . $b->format('j M Y');
    }

    /**
     * Coerce a 'Y-m-d' string (or DateTime) to a midnight DateTime.
     */
    protected function _toDate($value)
    {
        if ($value instanceof DateTime) {
            $d = clone $value;
            $d->setTime(0, 0, 0);
            return $d;
        }
        $d = DateTime::createFromFormat('Y-m-d', (string) $value);
        if ($d instanceof DateTime) {
            $d->setTime(0, 0, 0);
            return $d;
        }
        return false;
    }
}

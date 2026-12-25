<?php
/**
 * Renders the approved course-flyer design (the one signed off in the sample)
 * for a given product. Used by the backend preview, the reviewer email, and the
 * MailerLite blast so all three show the identical design.
 *
 * The QR points at the live course page. In EMAIL, embedded data-URI images are
 * stripped by Gmail, so the QR must be a hosted image URL. It is generated at
 * render time and uploaded to Cloudflare R2 (static CDN, up even during app
 * redeploys — Gmail's image proxy caches a failed fetch per URL, so an origin
 * 502 at open time shows a permanently broken QR; incident 2026-07-16). The
 * same-origin route (newsletter-review/qr) remains as fallback when R2 is
 * unreachable/unconfigured, and keeps QRs in already-sent emails working.
 */
class MMD_Marketing_Helper_Flyer extends Mage_Core_Helper_Abstract
{
    /** Course data the flyer needs — lightweight attribute reads (no full
     *  product load, which pulls the options collection and fails on CLI). */
    /**
     * @param string|null $prefDate  optional 'Y-m-d' intake preference (queue
     *   special instruction). It can only PROMOTE a date the course actually
     *   publishes (Course Date options / course_runs) to the front of the
     *   flyer's intake list — an unknown date is ignored, so a blast can never
     *   advertise an intake the course does not sell.
     */
    public function courseData($productId, $prefDate = null)
    {
        $productId = (int) $productId;
        $res  = Mage::getResourceModel('catalog/product');
        $raw  = function ($attr) use ($res, $productId) {
            // The live store view's value, not the global default: a site's real
            // fee and URL are store-level (MY: 328 of 495 prices differ from store 0).
            return (string) $res->getAttributeRawValue($productId, $attr, Mage::app()->getDefaultStoreView()->getId());
        };
        $sku = (string) Mage::getSingleton('core/resource')->getConnection('core_read')
            ->fetchOne('SELECT sku FROM ' . Mage::getSingleton('core/resource')->getTableName('catalog/product')
                     . ' WHERE entity_id = ?', array($productId));
        if ($sku === '') {
            return null;
        }
        $name = $raw('name');
        $base = rtrim(Mage::getStoreConfig('web/unsecure/base_url'), '/');
        $urlKey = $raw('url_key');
        $courseUrl = $urlKey ? $base . '/' . $urlKey . '.html' : $base;

        // funding badges are Magento tags on the product (memory: funding_badges_via_tags)
        $badges = array();
        $hasAiTools = false;
        try {
            $res  = Mage::getSingleton('core/resource');
            $conn = $res->getConnection('core_read');
            $rows = $conn->fetchCol(
                'SELECT DISTINCT t.name FROM ' . $res->getTableName('tag') . ' t'
              . ' JOIN ' . $res->getTableName('tag/relation') . ' r ON r.tag_id = t.tag_id'
              . ' WHERE r.product_id = ?', array((int) $productId)
            );
            // UTAP shows only on courses carrying the UTAP tag (= e2i-approved, live on
            // the UTAP system). The Aug 2026 outbound ban was lifted on 2026-11-04.
            $allowed = array('WSQ','SkillsFuture Credit','PSEA','UTAP','SFEC','MCES','Absentee Payroll','IBF','HRDF');
            foreach ($rows as $n) { if (in_array($n, $allowed, true)) $badges[] = $n; }
            // The 6-month free AI tools subscription is a BONUS, not funding — it must
            // not sit in the "Offset your fee with" strip, so it gets its own flag and
            // its own band. Same tag that drives the storefront pill + perk card.
            $hasAiTools = in_array('Free AI Subscription', $rows, true);
        } catch (Exception $e) { /* badges are optional */ }
        // Partner sites (MY/GH) clone SG's catalogue tags but sell none of SG's
        // funding or the Singaporeans-only AI perk: MY keeps HRD Corp, GH nothing.
        $cc = Mage::helper('mmd_marketing/blastguard')->siteCountry();
        if ($cc !== 'SG') {
            $badges     = $cc === 'MY' ? array_values(array_intersect($badges, array('HRDF'))) : array();
            $hasAiTools = false;
        }

        // Persuasive "why take this" blurb — real per-course marketing copy, not
        // the factual syllabus. Prefer short_description, fall back to meta_description.
        // Decode entities AFTER strip_tags (catalog copy carries &rsquo;/&nbsp; which
        // would otherwise be re-escaped at render and show literally), then collapse
        // Unicode whitespace (Microsoft-paste NBSP/U+202F — see memory
        // feedback_short_description_unicode_whitespace) so the trim is clean.
        $blurb = html_entity_decode(strip_tags((string) ($raw('short_description') ?: $raw('meta_description'))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $blurb = trim(preg_replace('/\s+/u', ' ', str_replace("\xc2\xa0", ' ', $blurb)));

        // Next 2 upcoming class intakes — drives urgency + signup. PRIMARY source is
        // the LMS "Course Date" custom-option values (the confirmed published schedule
        // a learner picks at checkout); course_runs only fills once orders form a class,
        // so it is empty for a course whose next dates haven't been ordered yet. Parse
        // each option title ("8 Jul 2026 (Wed)", "5/6 Aug 2026 Evening (Wed/Thu)"),
        // keep future dates, take the soonest 2.
        $runs = array();
        try {
            $all  = $this->publishedIntakeDates($productId);
            $seen = array();
            foreach ($all as $p) { $seen[$p['date']] = true; }
            // Intake preference (queue special instruction): promote the requested
            // date to the front IF the course really publishes it; else soonest-first.
            $pd = trim((string) $prefDate);
            if ($pd !== '' && isset($seen[$pd])) {
                usort($all, function ($a, $b) use ($pd) {
                    if ($a['date'] === $pd) { return -1; }
                    if ($b['date'] === $pd) { return 1; }
                    return $a['ts'] <=> $b['ts'];
                });
            }
            foreach (array_slice($all, 0, 2) as $p) {
                $runs[] = array(
                    'course_start_date' => $p['date'],
                    'course_start_time' => $p['evening'] ? '19:00:00' : '09:00:00',
                    'course_end_date'   => $p['date'],
                );
            }
        } catch (Exception $e) { /* runs optional */ }

        // "What you'll walk out able to do" — outcome-framed value stack. We do NOT
        // copy the course-page syllabus verbatim; the flyer is a funnel, so each line
        // is a pain-point -> tangible result the reader can picture, in plain English.
        // Curated per flagship course; otherwise reframed from THIS course's own
        // topics so every flyer reads differently (no repeated generic lines).
        $topics   = $this->parseTopics((string) $raw('description'));
        $outcomes = $this->courseOutcomes($sku, $name, $topics);
        $journey  = $this->courseJourney($sku, $topics);

        // Per-course visual identity: a flagship course gets its own accent
        // palette (+ optional logo); everything else keeps the default blue.
        // _mergedPitch() = curated code + stored per-SKU design refinements, so a
        // manager's change-request can override any part as DATA (no redeploy).
        $pitch  = $this->_mergedPitch();
        $key    = trim((string) $sku);
        $accent = (isset($pitch[$key]['accent']) && is_array($pitch[$key]['accent']))
            ? $pitch[$key]['accent']
            : array('#2563eb', '#eaf0fe', '#c7d7fe');

        // Days = duration / 8h, min 1. Drives the hero eyebrow + Day-labelled journey.
        $durHrs = (float) preg_replace('/[^0-9.]/', '', (string) $raw('duration'));
        $days   = $durHrs > 0 ? max(1, (int) round($durHrs / 8)) : 1;

        return array(
            'id'        => $productId,
            'sku'       => $sku,
            'name'      => $name,
            'raw_name'  => $name,
            'price'     => (float) $raw('price'),
            'duration'  => $raw('duration'),
            'days'      => $days,
            'url'       => $courseUrl,
            'badges'    => $badges,
            'ai_tools'  => $hasAiTools,
            'blurb'     => $blurb,
            'is_wsq'    => $cc === 'SG' && ((stripos($sku, 'TGS-') === 0) || in_array('WSQ', $badges, true)),
            'runs'      => $runs,
            'outcomes'  => $outcomes,
            'journey'   => $journey,
            // Closing half of the certificate line, per SKU (see the $cert build).
            'cert_tail' => isset($pitch[$key]['cert_tail']) ? $pitch[$key]['cert_tail'] : '',
            'accent'    => $accent[0],
            'accent_bg' => $accent[1],
            'accent_br' => $accent[2],
            // Dark-surface palette (hero / QR band / funding card / footer). A
            // colour refinement ships all of these together — see _colorSchemes().
            'ink'       => isset($pitch[$key]['ink'])      ? $pitch[$key]['ink']      : '#0a1020',
            'ink_soft'  => isset($pitch[$key]['ink_soft']) ? $pitch[$key]['ink_soft'] : '#12203f',
            'ink_br'    => isset($pitch[$key]['ink_br'])   ? $pitch[$key]['ink_br']   : '#22345c',
            'eyebrow'   => isset($pitch[$key]['eyebrow'])  ? $pitch[$key]['eyebrow']  : '#22d3ee',
            'logo'      => isset($pitch[$key]['logo']) ? $pitch[$key]['logo'] : '',
            // Social-proof band — switched on per SKU by a brief / change request
            // (detectSocialProofRequest); the numbers are always live data.
            'proof'     => !empty($pitch[$key]['social_proof']) ? $this->socialProof($productId) : null,
            'proof_flags' => isset($pitch[$key]['social_proof']) ? $pitch[$key]['social_proof'] : null,
            // Trainer band: switched on per SKU by a brief (detectTrainerRequest);
            // the profile is stored data (trainerProfile), never AI copy.
            'trainer'   => !empty($pitch[$key]['trainer']) ? $this->trainerProfile($sku) : null,
        );
    }

    /**
     * Curated code pitch overlaid with stored per-SKU DESIGN REFINEMENTS. This is
     * the mechanism that makes manager change-requests actually change the design:
     * a refinement (JSON keyed by SKU in core_config
     * `mmd_marketing/newsletter/design_refinements`) can override hook / outcomes /
     * journey / accent / logo for one course, and regeneration re-reads it — so the
     * next iteration differs, driven by the feedback, with no code deploy. Curated
     * code is the base; refinements win key-by-key.
     */
    protected function _mergedPitch()
    {
        $base = $this->_curatedPitch();
        foreach ($this->_designRefinements() as $sku => $ov) {
            if (!is_array($ov)) { continue; }
            $sku = trim((string) $sku);
            $base[$sku] = (isset($base[$sku]) && is_array($base[$sku])) ? array_merge($base[$sku], $ov) : $ov;
        }
        return $base;
    }

    /**
     * Flyer copy and QA generate with OpenAI on every site (admin 2026-11-07), with no
     * Claude failover. Throws DomainException on failure so a revision is held, not faked.
     */
    protected function _generate($prompt)
    {
        return Mage::getModel('mmd_rolemanager/aiProvider')->invokeOpenAiOnly($prompt, 'You are a course-marketing copywriter. Output ONLY the exact JSON object requested, without markdown fences or commentary.');
    }

    /** Stored per-SKU design refinements (JSON keyed by SKU). Read straight from
     *  core_config_data so a saveConfig() earlier in the same request is honoured. */
    /**
     * Every FUTURE intake date this course actually sells, soonest first — the
     * single source of truth for flyer dates. PRIMARY: the "Course Date"
     * custom-option titles (the confirmed published schedule a learner picks at
     * checkout — "8 Jul 2026 (Wed)", "5/6 Aug 2026 Evening (Wed/Thu)").
     * FALLBACK: materialised course_runs (only fills once orders form a class).
     * Also serves the queue UI's intake picker, so the admin can only ever pin
     * a date that really exists.
     *
     * @return array of ['ts' => int, 'date' => 'Y-m-d', 'evening' => bool]
     */
    public function publishedIntakeDates($productId)
    {
        $rc   = Mage::getSingleton('core/resource');
        $conn = $rc->getConnection('core_read');
        $titles = $conn->fetchCol(
            'SELECT tt.title FROM ' . $rc->getTableName('catalog/product_option') . ' o'
          . ' JOIN ' . $rc->getTableName('catalog/product_option_type_value') . ' v ON v.option_id = o.option_id'
          . ' JOIN ' . $rc->getTableName('catalog/product_option_type_title') . ' tt ON tt.option_type_id = v.option_type_id AND tt.store_id = 0'
          . ' JOIN ' . $rc->getTableName('catalog/product_option_title') . ' ot ON ot.option_id = o.option_id AND ot.store_id = 0'
          . " WHERE o.product_id = ? AND ot.title = 'Course Date'"
          . ' ORDER BY v.sort_order ASC, v.option_type_id ASC',
            array((int) $productId)
        );
        $today = strtotime('today');
        $all = array();
        $seen = array();
        foreach ($titles as $t) {
            // Take the leading "<day>[/<day2>...|-<dayN>] <Mon> <Year>" — first day of a
            // range ("9/10/16/17 Jan 2027" -> 9 Jan, "22-25 Dec 2026" -> 22 Dec).
            if (!preg_match('/(\d{1,2})(?:\s*[\/-]\s*\d{1,2})*\s+([A-Za-z]{3,})\s+(\d{4})/', (string) $t, $m)) { continue; }
            $ts = strtotime($m[1] . ' ' . $m[2] . ' ' . $m[3]);
            if (!$ts || $ts < $today) { continue; }
            $date = date('Y-m-d', $ts);
            if (isset($seen[$date])) { continue; }   // one row per calendar date
            $seen[$date] = true;
            $all[] = array('ts' => $ts, 'date' => $date, 'evening' => (stripos((string) $t, 'evening') !== false));
        }
        if (empty($all)) {
            foreach ($conn->fetchAll(
                'SELECT course_start_date, course_start_time FROM ' . $rc->getTableName('course_runs')
              . ' WHERE product_id = ? AND course_start_date >= CURDATE() ORDER BY course_start_date ASC',
                array((int) $productId)) as $r) {
                $d = (string) $r['course_start_date'];
                if (isset($seen[$d])) { continue; }
                $seen[$d] = true;
                $all[] = array('ts' => (int) strtotime($d), 'date' => $d,
                               'evening' => (strpos((string) $r['course_start_time'], '19:') === 0));
            }
        }
        usort($all, function ($a, $b) { return $a['ts'] <=> $b['ts']; });
        return $all;
    }

    /**
     * COLOUR SCHEMES — the vocabulary a special instruction / change-request can
     * name ("use a green colour scheme", "make it teal"). Each entry is a COMPLETE,
     * self-consistent palette, not just one swatch, because the flyer paints five
     * different surfaces and they must move together:
     *
     *   accent    - buttons, links, the logo chip
     *   accent_bg - tinted panel fills          accent_br - their borders
     *   ink       - the big dark hero / QR band / funding card / footer
     *   ink_soft  - the SKU chip fill on top of `ink`   ink_br - its border
     *   eyebrow   - the small uppercase label on `ink` (must pop on it)
     *
     * WHY THIS EXISTS (bug 2026-08-24): asking for "green" used to change nothing.
     * regenerateCopy() only ever persisted hook/outcomes/journey — never a colour —
     * and the dark bands were hardcoded #0a1020, so the palette could not move even
     * in principle. A rework came back with new words on the same black design.
     * Keep colour a FIRST-CLASS refinement key; never re-hardcode a surface below.
     */
    protected function _colorSchemes()
    {
        return array(
            'blue'   => array('accent' => array('#2563eb', '#eaf0fe', '#c7d7fe'), 'ink' => '#0a1020', 'ink_soft' => '#12203f', 'ink_br' => '#22345c', 'eyebrow' => '#22d3ee'),
            'green'  => array('accent' => array('#047857', '#dcf7ea', '#a7e8cb'), 'ink' => '#06231a', 'ink_soft' => '#0d3a2b', 'ink_br' => '#1b5c45', 'eyebrow' => '#4ade80'),
            'teal'   => array('accent' => array('#0d9488', '#d6f5f2', '#9fe4dd'), 'ink' => '#06231f', 'ink_soft' => '#0c3a34', 'ink_br' => '#1a5b53', 'eyebrow' => '#5eead4'),
            'purple' => array('accent' => array('#7c3aed', '#efe7fe', '#d6c4fb'), 'ink' => '#170a2e', 'ink_soft' => '#26134a', 'ink_br' => '#3d2470', 'eyebrow' => '#c4b5fd'),
            'orange' => array('accent' => array('#c2410c', '#fdeede', '#f5cfa8'), 'ink' => '#2a1103', 'ink_soft' => '#431c06', 'ink_br' => '#6b2f0e', 'eyebrow' => '#fdba74'),
            'red'    => array('accent' => array('#b91c1c', '#fde5e5', '#f6bcbc'), 'ink' => '#2b0a0a', 'ink_soft' => '#451212', 'ink_br' => '#6d2020', 'eyebrow' => '#fca5a5'),
            'pink'   => array('accent' => array('#ea4b71', '#fdeaef', '#f7c9d5'), 'ink' => '#2c0a16', 'ink_soft' => '#471226', 'ink_br' => '#6f1f3c', 'eyebrow' => '#fda4c0'),
            'navy'   => array('accent' => array('#1d4ed8', '#e6edff', '#c3d4fe'), 'ink' => '#050c1c', 'ink_soft' => '#0f1c38', 'ink_br' => '#1e3157', 'eyebrow' => '#7dd3fc'),
        );
    }

    /**
     * Detect a colour-scheme request inside free text (a queue special instruction
     * or a manager change-request) and return the refinement keys to persist, or
     * null when no colour was asked for. Matches a named scheme ("green", "teal")
     * or an explicit hex ("#0a7d3c"), the hex deriving its own dark surfaces.
     *
     * Deliberately conservative: it requires a colour word to appear near a
     * design word (colour / scheme / theme / palette / design / look) so an
     * instruction about CONTENT — "cover the green energy transition module" —
     * cannot silently repaint the flyer.
     */
    public function detectColorRequest($text)
    {
        $t = strtolower(trim((string) $text));
        if ($t === '') { return null; }
        $designish = '(colou?r|scheme|theme|palette|design|look|styling|branding)';

        // Explicit hex wins — "#0a7d3c" is unambiguous.
        if (preg_match('/#([0-9a-f]{6})\b/i', $t, $m)) {
            return $this->paletteFromHex('#' . strtolower($m[1]));
        }
        // Any CSS colour name the admin types resolves too — the named schemes
        // above are hand-tuned presets, NOT a whitelist. Anything else falls back
        // to deriving a full palette from that colour's hex, so "make it maroon"
        // works without shipping a preset for every colour.
        $extra = array(
            'maroon' => '#7f1d1d', 'crimson' => '#dc143c', 'magenta' => '#c026d3',
            'violet' => '#8b5cf6', 'indigo' => '#4f46e5', 'cyan' => '#0891b2',
            'turquoise' => '#14b8a6', 'emerald' => '#059669', 'lime' => '#65a30d',
            'olive' => '#4d7c0f', 'amber' => '#b45309', 'gold' => '#a16207',
            'yellow' => '#a16207', 'brown' => '#78350f', 'slate' => '#334155',
            'grey' => '#334155', 'gray' => '#334155', 'black' => '#0a1020',
            'charcoal' => '#1f2937', 'burgundy' => '#7f1d1d', 'mint' => '#10b981',
            'aqua' => '#06b6d4', 'coral' => '#f97316', 'salmon' => '#fb7185',
        );
        foreach ($this->_colorSchemes() as $name => $p) {
            if (strpos($t, $name) === false) { continue; }
            // The colour word must sit near a design word, in either order.
            if (preg_match('/' . $name . '\W+(\w+\W+){0,3}?' . $designish . '/', $t)
             || preg_match('/' . $designish . '\W+(\w+\W+){0,3}?' . $name . '/', $t)) {
                return array(
                    'accent'    => $p['accent'],
                    'ink'       => $p['ink'],
                    'ink_soft'  => $p['ink_soft'],
                    'ink_br'    => $p['ink_br'],
                    'eyebrow'   => $p['eyebrow'],
                    '_color'    => $name,
                );
            }
        }
        // Not a preset — try the wider colour vocabulary, same nearness rule.
        foreach ($extra as $name => $hex) {
            if (strpos($t, $name) === false) { continue; }
            if (preg_match('/' . $name . '\W+(\w+\W+){0,3}?' . $designish . '/', $t)
             || preg_match('/' . $designish . '\W+(\w+\W+){0,3}?' . $name . '/', $t)) {
                return $this->paletteFromHex($hex);
            }
        }
        return null;
    }

    /**
     * Build a full palette from one accent hex: a light tint + border for panels,
     * and a very dark, slightly hue-shifted `ink` for the hero band, so a custom
     * hex gets the same coherent treatment as a named scheme.
     */
    public function paletteFromHex($hex)
    {
        $hex = ltrim((string) $hex, '#');
        if (strlen($hex) !== 6) { return null; }
        $r = hexdec(substr($hex, 0, 2)); $g = hexdec(substr($hex, 2, 2)); $b = hexdec(substr($hex, 4, 2));
        $mix = function ($c, $target, $amt) { return (int) round($c + ($target - $c) * $amt); };
        $rgb = function ($r, $g, $b) { return sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b))); };
        return array(
            'accent'   => array(
                '#' . strtolower($hex),
                $rgb($mix($r, 255, .90), $mix($g, 255, .90), $mix($b, 255, .90)),   // tint
                $rgb($mix($r, 255, .70), $mix($g, 255, .70), $mix($b, 255, .70)),   // border
            ),
            'ink'      => $rgb($mix($r, 8, .90), $mix($g, 12, .90), $mix($b, 20, .90)),
            'ink_soft' => $rgb($mix($r, 8, .80), $mix($g, 12, .80), $mix($b, 20, .80)),
            'ink_br'   => $rgb($mix($r, 8, .66), $mix($g, 12, .66), $mix($b, 20, .66)),
            'eyebrow'  => $rgb($mix($r, 255, .55), $mix($g, 255, .55), $mix($b, 255, .55)),
            '_color'   => '#' . strtolower($hex),
        );
    }

    /**
     * Does a brief / change request ask for social proof (review count, rating,
     * popularity, learner testimonials)? Those are DATA blocks the AI copy step
     * cannot produce — it only writes hook/outcomes/journey — so before this
     * the ask was silently dropped (2026-10-25, TGS-2025052468). A match turns
     * on the render()-side social-proof band, fed by real review data only.
     */
    public function detectSocialProofRequest($text)
    {
        return (bool) preg_match(
            '/\b(reviews?|ratings?|rated|stars?|testimonials?|popular(ity)?|social[\s-]proof|learners?\W+(say|feedback|quotes?))\b/i',
            (string) $text);
    }

    /**
     * Real social proof for one course: the storefront review summary (count +
     * average), page views (aggregated tables — raw report_event is pruned
     * daily), learners enrolled (non-cancelled order qty) and up to 2 genuine
     * 5-star learner quotes. Never invents anything: missing data = omitted.
     */
    /**
     * MySkillsFuture course rating per SKU ({rating, ratings, attended, as_of}),
     * stored in core_config `mmd_marketing/newsletter/sf_ratings` (JSON keyed by
     * SKU). Stored, not fetched: courses.myskillsfuture.gov.sg 403s server-side
     * requests and the public course-detail JSON carries no rating fields.
     */
    public function sfRating($sku)
    {
        try {
            $res = Mage::getSingleton('core/resource');
            $raw = $res->getConnection('core_read')->fetchOne(
                'SELECT value FROM ' . $res->getTableName('core/config_data')
              . " WHERE path = 'mmd_marketing/newsletter/sf_ratings' AND scope = 'default' AND scope_id = 0 LIMIT 1");
            $all = json_decode((string) $raw, true);
            $r = (is_array($all) && isset($all[trim((string) $sku)])) ? $all[trim((string) $sku)] : null;
            return (is_array($r) && !empty($r['rating'])) ? $r : null;
        } catch (Exception $e) {
            return null;
        }
    }

    /** Does a brief / change request ask to show the trainer (name, credentials, LinkedIn, GitHub)? */
    public function detectTrainerRequest($text)
    {
        return (bool) preg_match('/\b(trainers?|instructors?|facilitators?|taught\s+by|linkedin|github)\b/i', (string) $text);
    }

    /**
     * Trainer shown on a course's flyer: {name, title, credentials[], bio, linkedin, github, photo},
     * stored in core_config `mmd_marketing/newsletter/trainer_profiles` (JSON keyed by SKU).
     * Stored, not generated: credentials and links must be exactly what the trainer gave.
     */
    public function trainerProfile($sku)
    {
        try {
            $res = Mage::getSingleton('core/resource');
            $raw = $res->getConnection('core_read')->fetchOne(
                'SELECT value FROM ' . $res->getTableName('core/config_data')
              . " WHERE path = 'mmd_marketing/newsletter/trainer_profiles' AND scope = 'default' AND scope_id = 0 LIMIT 1");
            $all = json_decode((string) $raw, true);
            $t = (is_array($all) && isset($all[trim((string) $sku)])) ? $all[trim((string) $sku)] : null;
            return (is_array($t) && !empty($t['name'])) ? $t : null;
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * QA: does the rendered flyer satisfy EVERY instruction it was built from?
     * $instructions = ordered list of ['label' => 'Design brief'|'Change request N',
     * 'text' => ...]; later ones override earlier ones. Each is split into atomic,
     * checkable requirements and verified against the flyer the reader actually
     * sees (visible text + design facts). Returns
     *   ['pass' => bool|null, 'checks' => [[requirement, source, done, evidence]], 'error' => string]
     * pass=null means QA could not run (AI unavailable / unparseable).
     */
    public function qaCheck($productId, $html, array $instructions, array $meta = array())
    {
        $out = array('pass' => null, 'checks' => array(), 'error' => '');
        if (!$instructions) { $out['pass'] = true; return $out; }
        $text = preg_replace('#<(style|script)\b.*?</\1>#is', ' ', (string) $html);
        $text = preg_replace('#<(br|/div|/td|/tr|/li|/h1|/p)\b[^>]*>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace("/[ \t\x{00a0}]+/u", ' ', preg_replace("/\s*\n\s*/", "\n", $text)));
        // $meta: subject / preheader — the inbox line is part of the design the
        // instructions may target ("...and in the subject").
        $head = '';
        if (!empty($meta['subject']))   { $head .= "EMAIL SUBJECT LINE: " . trim((string) $meta['subject']) . "\n"; }
        if (!empty($meta['preheader'])) { $head .= "PREHEADER (inbox preview text): " . trim((string) $meta['preheader']) . "\n"; }
        if ($head !== '') { $text = $head . "\n" . $text; }
        $c = $this->courseData($productId);
        $facts = 'Accent colour: ' . ($c ? $c['accent'] : '?') . '; dark band colour: ' . ($c ? $c['ink'] : '?') . '.';

        $list = array();
        foreach (array_values($instructions) as $i => $in) {
            $list[] = ($i + 1) . '. [' . $in['label'] . '] ' . trim(preg_replace('/\s+/u', ' ', (string) $in['text']));
        }
        $prompt = "You are a strict QA reviewer for a course marketing email flyer. Check that the flyer below satisfies EVERY instruction it was built from.\n\n"
            . "INSTRUCTIONS, in order (a later one overrides an earlier one where they conflict):\n" . implode("\n", $list) . "\n\n"
            . "Split each instruction into atomic, checkable requirements (e.g. 'shows the number of reviews', 'does NOT show page views', 'shows the MySkillsFuture rating'). Drop any requirement a later instruction overrides. "
            . "A purely subjective ask (e.g. 'don't just follow the standard template') is done when the flyer visibly carries the other requested changes. "
            . "Judge ONLY from the flyer content below; quote the flyer text you relied on as evidence, or say what is missing.\n\n"
            . "DESIGN FACTS: {$facts}\n\nFLYER (subject line, preheader, then the visible text top to bottom):\n" . mb_substr($text, 0, 9000) . "\n\n"
            . "Return ONLY JSON: {\"checks\":[{\"requirement\":\"...\",\"source\":<instruction number>,\"done\":true|false,\"evidence\":\"...\"}]}";
        try {
            $raw = $this->_generate($prompt);
        } catch (Exception $e) {
            $out['error'] = $e->getMessage();
            return $out;
        }
        $raw = preg_replace('/^\s*```[a-z]*\s*|\s*```\s*$/i', '', trim((string) $raw));
        if (preg_match('/\{.*\}/s', $raw, $m)) { $raw = $m[0]; }
        $j = json_decode($raw, true);
        if (!is_array($j) || empty($j['checks']) || !is_array($j['checks'])) {
            $out['error'] = 'QA reviewer returned no usable result';
            return $out;
        }
        $pass = true;
        foreach ($j['checks'] as $ck) {
            if (!is_array($ck) || empty($ck['requirement'])) { continue; }
            $done = !empty($ck['done']);
            $pass = $pass && $done;
            $out['checks'][] = array(
                'requirement' => mb_substr(trim((string) $ck['requirement']), 0, 300),
                'source'      => isset($ck['source']) ? (int) $ck['source'] : 0,
                'done'        => $done,
                'evidence'    => mb_substr(trim((string) (isset($ck['evidence']) ? $ck['evidence'] : '')), 0, 300),
            );
        }
        if (!$out['checks']) { $out['error'] = 'QA reviewer returned no checks'; return $out; }
        $out['pass'] = $pass;
        return $out;
    }

    /** Social-proof elements the render can show, in display order. */
    public function proofElements()
    {
        return array(
            'rating'    => 'average learner rating on our website',
            'reviews'   => 'number of learner reviews on our website',
            'sf_rating' => 'the TRAQOM course rating on the MySkillsFuture / SkillsFuture website',
            'enrolled'  => 'number of learners enrolled',
            'views'     => 'number of course page views',
            'quotes'    => 'two real 5-star learner review quotes',
        );
    }

    public function socialProof($productId)
    {
        $productId = (int) $productId;
        $res  = Mage::getSingleton('core/resource');
        $conn = $res->getConnection('core_read');
        $out  = array('reviews' => 0, 'rating' => 0.0, 'views' => 0, 'enrolled' => 0, 'quotes' => array(),
            'sf' => $this->sfRating($conn->fetchOne('SELECT sku FROM ' . $res->getTableName('catalog/product')
                . ' WHERE entity_id = ?', array($productId))));
        try {
            $sum = $conn->fetchRow(
                'SELECT reviews_count, rating_summary FROM ' . $res->getTableName('review/review_aggregate')
              . ' WHERE entity_pk_value = ? AND entity_type = 1 AND store_id IN (0, 1)'
              . ' ORDER BY store_id DESC LIMIT 1', array($productId));
            if ($sum) {
                $out['reviews'] = (int) $sum['reviews_count'];
                $out['rating']  = round(((float) $sum['rating_summary']) / 20, 1);   // percent -> /5
            }
        } catch (Exception $e) { /* optional */ }
        try {
            $out['views'] = (int) $conn->fetchOne(
                'SELECT SUM(views_num) FROM ' . $res->getTableName('reports/viewed_aggregated_yearly')
              . ' WHERE product_id = ? AND store_id = 1', array($productId));
        } catch (Exception $e) { /* optional */ }
        try {
            $out['enrolled'] = (int) $conn->fetchOne(
                'SELECT SUM(i.qty_ordered) FROM ' . $res->getTableName('sales/order_item') . ' i'
              . ' JOIN ' . $res->getTableName('sales/order') . ' o ON o.entity_id = i.order_id'
              . " WHERE i.product_id = ? AND i.parent_item_id IS NULL AND o.state NOT IN ('canceled','closed')",
                array($productId));
        } catch (Exception $e) { /* optional */ }
        try {
            // Latest approved 5-star reviews with real text; longest clean,
            // unreserved ones first (a "but..." or "should..." is not a pull quote).
            $rows = $conn->fetchAll(
                'SELECT d.nickname, d.detail FROM ' . $res->getTableName('review/review') . ' r'
              . ' JOIN ' . $res->getTableName('review/review_detail') . ' d ON d.review_id = r.review_id'
              . ' WHERE r.entity_pk_value = ? AND r.status_id = 1 AND CHAR_LENGTH(d.detail) BETWEEN 50 AND 300'
              . ' AND (SELECT MIN(v.percent) FROM ' . $res->getTableName('rating/rating_option_vote') . ' v'
              . '      WHERE v.review_id = r.review_id) = 100'
              . ' ORDER BY r.review_id DESC LIMIT 80', array($productId));
            $neg = '/\b(but|however|should|could|would|prefer|need to|do not|don\'t|not enough|too (fast|short|long|rushed)|more (details?|time)|improve)\b/i';
            $ok  = array();
            foreach ($rows as $r) {
                $txt = trim(preg_replace('/\s+/u', ' ', (string) $r['detail']));
                if (!mb_check_encoding($txt, 'UTF-8') || strpos($txt, "\xEF\xBF\xBD") !== false
                    || strpos($txt, '??') !== false || preg_match($neg, $txt)) { continue; }
                // "Jian Feng HO" -> "Jian Feng H." — enough to be real, not a full name.
                $parts = preg_split('/\s+/u', trim(preg_replace('/\(.*?\)/u', '', (string) $r['nickname'])));
                $last  = count($parts) > 1 ? array_pop($parts) : '';
                $who   = trim(implode(' ', array_map(function ($p) { return mb_convert_case($p, MB_CASE_TITLE, 'UTF-8'); }, $parts))
                    . ($last !== '' ? ' ' . mb_strtoupper(mb_substr($last, 0, 1)) . '.' : ''));
                $ok[] = array('text' => $txt, 'who' => $who);
            }
            usort($ok, function ($a, $b) { return mb_strlen($b['text']) <=> mb_strlen($a['text']); });
            $out['quotes'] = array_slice($ok, 0, 2);
        } catch (Exception $e) { /* optional */ }
        return $out;
    }

    protected function _designRefinements()
    {
        try {
            $res = Mage::getSingleton('core/resource');
            $raw = $res->getConnection('core_read')->fetchOne(
                'SELECT value FROM ' . $res->getTableName('core/config_data')
              . " WHERE path = 'mmd_marketing/newsletter/design_refinements'"
              . ' AND scope = ? AND scope_id = 0 LIMIT 1',
                array('default')
            );
            $j = json_decode((string) $raw, true);
            return is_array($j) ? $j : array();
        } catch (Exception $e) {
            return array();
        }
    }

    /**
     * Merge a refinement fragment into the per-SKU design_refinements store and
     * flush config so render() sees it on the very next call. Split out of
     * regenerateCopy() so a COLOUR-only brief can be persisted independently of
     * the AI copy step — a failed copy generation must not swallow the palette.
     */
    protected function _persistRefinement($sku, array $fragment)
    {
        $sku = trim((string) $sku);
        if ($sku === '' || !$fragment) { return; }
        $all = $this->_designRefinements();
        $all[$sku] = array_merge(
            isset($all[$sku]) && is_array($all[$sku]) ? $all[$sku] : array(),
            $fragment
        );
        Mage::getModel('core/config')->saveConfig('mmd_marketing/newsletter/design_refinements', json_encode($all));
        Mage::app()->getCacheInstance()->cleanType('config');
    }

    /**
     * AI-REGENERATE the flyer copy for one course — hook, outcomes and learning
     * journey — from the course's OWN content, the manager's feedback and what past
     * blasts have taught us. This is the fix for "the text cannot be templated": the
     * copy is generated fresh by Claude each iteration, so it is course-specific and
     * moves with the feedback, instead of a hardcoded per-SKU block. The result is
     * persisted into the per-SKU design_refinements store, which _mergedPitch() then
     * overlays, so render() picks it up on the very next call.
     *
     * Returns the generated copy array on success, or null if generation failed (the
     * caller then falls back to the curated pitch / topic reframing — never a crash).
     *
     * @param string $feedback  the manager's change-request text (drives the rewrite)
     */
    /** SG course carrying the UTAP tag (e2i-approved). Partner sites never claim UTAP. */
    public function hasUtapTag($productId)
    {
        if (Mage::helper('mmd_marketing/blastguard')->siteCountry() !== 'SG') { return false; }
        try {
            $res = Mage::getSingleton('core/resource');
            return (bool) $res->getConnection('core_read')->fetchOne(
                'SELECT 1 FROM ' . $res->getTableName('tag') . ' t'
              . ' JOIN ' . $res->getTableName('tag/relation') . ' r ON r.tag_id = t.tag_id'
              . " WHERE t.name = 'UTAP' AND r.product_id = ? LIMIT 1", array((int) $productId)
            );
        } catch (Exception $e) { return false; }
    }

    public function regenerateCopy($productId, $feedback = '')
    {
        $productId = (int) $productId;
        $res = Mage::getResourceModel('catalog/product');
        $raw = function ($attr) use ($res, $productId) {
            // The live store view's value, not the global default: a site's real
            // fee and URL are store-level (MY: 328 of 495 prices differ from store 0).
            return (string) $res->getAttributeRawValue($productId, $attr, Mage::app()->getDefaultStoreView()->getId());
        };
        $sku = trim((string) Mage::getSingleton('core/resource')->getConnection('core_read')
            ->fetchOne('SELECT sku FROM ' . Mage::getSingleton('core/resource')->getTableName('catalog/product')
                     . ' WHERE entity_id = ?', array($productId)));
        if ($sku === '') { return null; }

        // Reuse an existing AI copy only when there is NO new feedback to act on.
        // A change-request (feedback non-empty) ALWAYS regenerates, so the reader
        // never gets the same design twice after giving feedback.
        $fb0 = trim((string) $feedback);
        if ($fb0 === '') {
            $existing = $this->_designRefinements();
            if (!empty($existing[$sku]['_ai'])) { return $existing[$sku]; }
        }

        $name   = (string) $raw('name');
        $isWsq  = (stripos($sku, 'TGS-') === 0);
        $desc   = (string) ($raw('short_description') ?: $raw('meta_description'));
        $desc   = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($desc), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $topics = $this->parseTopics((string) $raw('description'));
        $durHrs = (float) preg_replace('/[^0-9.]/', '', (string) $raw('duration'));
        $days   = $durHrs > 0 ? max(1, (int) round($durHrs / 8)) : 1;

        // What past blasts taught us — the WIN patterns become guidance for this copy.
        $learnings = '';
        try {
            $cron = Mage::getModel('mmd_marketing/cron_flyer');
            if (method_exists($cron, 'designLearnings')) {
                $log = $cron->designLearnings();
                $wins = array();
                foreach ((array) $log as $e) {
                    if (isset($e['verdict']) && $e['verdict'] === 'win' && !empty($e['subject'])) {
                        $wins[] = '"' . $e['subject'] . '" (open ' . round(((float) ($e['open_rate'] ?? 0)) * 100, 1) . '%)';
                    }
                }
                if ($wins) { $learnings = 'Subject lines that beat our average: ' . implode('; ', array_slice($wins, -4)) . '.'; }
            }
        } catch (Exception $e) { /* learnings optional */ }

        $topicList = $topics ? implode('; ', array_slice($topics, 0, 10)) : '(no topic list parsed — use the description)';
        $fb = trim((string) $feedback);

        // On a rework, show Claude the REJECTED version so it diverges from it and
        // provably acts on the feedback (not a reword). HARD RULE: the manager's
        // feedback must be incorporated before a new approval email goes out.
        $prev = '';
        if ($fb !== '') {
            $ex = $this->_designRefinements();
            if (!empty($ex[$sku]['outcomes']) && is_array($ex[$sku]['outcomes'])) {
                $pl = array();
                foreach ($ex[$sku]['outcomes'] as $o) { $pl[] = '- ' . html_entity_decode((string) $o, ENT_QUOTES, 'UTF-8'); }
                if (!empty($ex[$sku]['hook'])) { array_unshift($pl, 'Hook: ' . html_entity_decode((string) $ex[$sku]['hook'], ENT_QUOTES, 'UTF-8')); }
                $prev = "PREVIOUS VERSION — the manager REJECTED this. Your rewrite MUST be clearly different from it and MUST fix exactly what the feedback flags:\n" . implode("\n", $pl) . "\n\n";
            }
        }

        $prompt = "You are a direct-response copywriter for " . $this->_brandName() . ", writing a course FLYER that must drive sign-ups. Write copy that is SPECIFIC to THIS course — name the actual tools, concepts and outcomes a learner gains. Never generic (\"learn by doing\", \"start from zero\", \"build something real\" are BANNED — they say nothing). Plain English, benefit-led, each line a concrete result the reader can picture. "
            . ($this->hasUtapTag($productId)
                ? "This course is UTAP-approved: you may say NTUC members can claim UTAP on the unfunded fee (subject to their annual cap) — never quote a dollar figure.\n\n"
                : "NEVER mention UTAP or NTUC UTAP funding — this course is not UTAP-approved.\n\n")
            . ($this->_partnerAudienceRule() !== '' ? $this->_partnerAudienceRule() . "\n\n" : '')
            . "COURSE\nTitle: {$name}\nCourse code: {$sku}\nWSQ funded: " . ($isWsq ? 'yes' : 'no') . "\nDuration: {$days} day(s)\nWhat it covers: {$desc}\nSyllabus topics: {$topicList}\n\n"
            . $prev
            . ($fb !== '' ? "MANAGER FEEDBACK you MUST act on (this is why the previous version was rejected — address every point directly, don't just reword):\n{$fb}\n\n" : "")
            . ($learnings !== '' ? "WHAT WORKS (from our past newsletter performance): {$learnings}\n\n" : "")
            . "HOW TO WRITE THE PITCH (admin rules, 2026-11-02 — the previous copy was rejected as boring):\n"
            . "- The outcomes are a SALES PITCH, not a syllabus. Each line = a result the reader WANTS, written as a promise: what they can do, how fast, what it saves or earns. Lead with the payoff, then the proof (the tool/concept). Example: 'Hand your Monday reports to an agent that writes and sends them while you sleep' beats 'Topic 2: set schedules for scheduled tasks'.\n"
            . "- NEVER start a line with 'Topic N', 'Module', 'Day N', 'Learn', 'Understand', 'Explore', 'Overview'. Never label outcomes by topic number. Use the syllabus as raw material only.\n"
            . "- Use the reader's language: 'you'/'your', active verbs, a vivid picture (a specific task, document, hour of the week, client). One idea per line.\n"
            . "- Name the real tools/agents by their exact names from the course content (never alter or misspell a product name, even if the feedback does).\n"
            . "- Bonuses, funding, free perks, ratings and prices are NOT outcomes — never put them in the outcomes list (the flyer shows them in their own bands).\n"
            . "- Journey steps are what they will have BUILT or DONE by the end of that block, phrased as an achievement ('By lunch your first agent answers from your own documents'), not a lecture title.\n\n"
            . "Return ONLY a JSON object, no markdown, no preamble, with EXACTLY these keys:\n"
            . "{\n"
            . "  \"hook\": \"one punchy sentence (<=200 chars) naming what they'll build/master in this specific course\",\n"
            . "  \"outcomes\": [\"5 specific, concrete outcomes — each names a real skill/tool/deliverable from THIS course, <=110 chars each\"],\n"
            . "  \"journey\": [{\"label\":\"short step label" . ($days > 1 ? " e.g. 'Day 1 · AM'" : "") . "\",\"do\":\"the specific thing they do/build in that step\"}]\n"
            . "}\n"
            . "journey MUST have " . ($days > 1 ? ($days * 2) . " steps (2 per day)" : "3-4 steps") . ", in order, each concrete to this course. Use plain ASCII punctuation.";

        // A colour ask must survive a copy-generation failure: the palette is
        // derived from the brief text alone and needs no AI. Persist it FIRST so
        // "make it green" repaints the design even if the words step fails
        // (otherwise the early returns below drop the colour on the floor).
        $palette = $this->detectColorRequest($fb0);
        if ($palette) { $this->_persistRefinement($sku, $palette); }
        // Same for a social-proof ask: render() builds that band from real review
        // data, so switch it on up front, independent of the words step.
        $wantsProof = $this->detectSocialProofRequest($fb0);
        $ex1 = $this->_designRefinements();
        if ($wantsProof && empty($ex1[$sku]['social_proof'])) { $this->_persistRefinement($sku, array('social_proof' => true)); }
        if ($this->detectTrainerRequest($fb0) && empty($ex1[$sku]['trainer'])) { $this->_persistRefinement($sku, array('trainer' => true)); }
        $ex1 = $this->_designRefinements();
        if (!empty($ex1[$sku]['trainer'])) {
            $prompt .= "\n\nThe flyer has a MEET YOUR TRAINER block built from stored data (name, credentials, LinkedIn, GitHub). Never put the trainer's name, credentials or links in your copy.";
        }

        // The social-proof block is DATA, but WHICH parts show is the instruction's
        // call ("drop page views, use the SkillsFuture rating") — so the model
        // returns per-element flags read from the whole instruction trail.
        $existing0 = $this->_designRefinements();
        $proofOn = $wantsProof || !empty($existing0[$sku]['social_proof']);
        if ($proofOn) {
            $sf = $this->sfRating($sku);
            $el = array();
            foreach ($this->proofElements() as $k => $label) {
                $el[] = '"' . $k . '": ' . $label
                    . ($k === 'sf_rating' ? ($sf ? ' (available: ' . $sf['rating'] . '/5 from ' . (int) $sf['ratings'] . ' ratings)' : ' (NOT available for this course)') : '');
            }
            $prompt .= "\n\nThe flyer has a SOCIAL PROOF block built from REAL data (never put ratings, counts or testimonials in your copy, never invent any). Its elements:\n- " . implode("\n- ", $el)
                . "\nAlso return a key \"proof\": an object with EVERY element above as true/false, reflecting ALL the instructions above (a later change request overrides an earlier one; an element the instructions never mention stays true unless it is 'enrolled' or 'views'). If the instructions remove the block entirely, set all to false.";
        }
        $out = $this->_generate($prompt);
        if ($out === '') { return null; }

        // Strip any ```json fence, then take the outermost {...}.
        $out = preg_replace('/^\s*```[a-z]*\s*|\s*```\s*$/i', '', trim($out));
        if (preg_match('/\{.*\}/s', $out, $mm)) { $out = $mm[0]; }
        $data = json_decode($out, true);
        if (!is_array($data) || empty($data['hook']) || empty($data['outcomes']) || !is_array($data['outcomes'])) {
            return null;
        }

        // Sanitise: entity-encode & normalise — the render escapes nothing in these
        // fields (curated copy carries intentional entities), so encode here.
        // outcomes + journey are injected into the HTML as-is (render does NOT escape
        // them — curated copy carries intentional entities), so entity-encode here.
        // hook is passed through htmlspecialchars() at render, so keep it PLAIN text.
        $enc = function ($s) { return htmlspecialchars(trim(preg_replace('/\s+/u', ' ', (string) $s)), ENT_QUOTES, 'UTF-8'); };
        $copy = array('_ai' => true);
        $copy['hook'] = trim(preg_replace('/\s+/u', ' ', (string) $data['hook']));
        $copy['outcomes'] = array();
        foreach (array_slice($data['outcomes'], 0, 6) as $o) {
            // Belt and braces for the "no syllabus labels" rule above.
            $o = preg_replace('/^\s*(Topic|Module|Day)\s*\d+\s*[:.\-\x{2013}]\s*/iu', '', (string) $o);
            $o = $enc($o);
            if ($o !== '') { $copy['outcomes'][] = $o; }
        }
        $copy['journey'] = array();
        if (!empty($data['journey']) && is_array($data['journey'])) {
            foreach (array_slice($data['journey'], 0, 8) as $st) {
                if (is_array($st) && !empty($st['do'])) {
                    $copy['journey'][] = array($enc(isset($st['label']) ? $st['label'] : ''), $enc($st['do']));
                }
            }
        }
        if (count($copy['outcomes']) < 3) { return null; }
        if ($proofOn) {
            $flags = array();
            foreach (array_keys($this->proofElements()) as $k) {
                $flags[$k] = isset($data['proof'][$k]) ? (bool) $data['proof'][$k] : !in_array($k, array('enrolled', 'views'), true);
            }
            $copy['social_proof'] = $flags;
        }

        // COLOUR REQUESTS ride the same channel (bug 2026-08-24: "change to green"
        // used to regenerate only the words and re-send the same black design —
        // colour was never persisted and the dark bands were hardcoded). Detect a
        // colour ask in the feedback/instruction and persist the full palette so
        // render() repaints every surface on the very next build.
        if ($palette) { $copy = array_merge($copy, $palette); }

        // Persist into the per-SKU refinements store so _mergedPitch() overlays it.
        $this->_persistRefinement($sku, $copy);
        return $copy;
    }

    /** Curated per-flagship-SKU flyer voice: [hook, outcomes[], journey[]]. See the
     *  `newsletter-design` skill for how to write and add these. Each `journey` step
     *  is [label, what-you-do] — the concrete class timeline the flyer shows so the
     *  reader can picture the day, not just an abstract list of benefits. */
    protected function _curatedPitch()
    {
        return array(
            // WSQ Agentic AI Applications with Claude Code — "build your own apps".
            'TGS-2025052468' => array(
                // Claude brand terracotta — a distinct identity vs the default blue.
                'accent' => array('#c2410c', '#fdeede', '#f5cfa8'),
                'hook' => 'Build your own apps with Claude Code — describe what you want in plain English and ship a working tool the same day, no coding background needed.',
                'outcomes' => array(
                    'Turn a plain-English idea into a working app &mdash; no computer-science degree needed.',
                    'Ship your first useful tool before lunch, then build a second one after.',
                    'Hand the boring, repetitive parts of your job to AI instead of doing them by hand.',
                    'Let Claude write, test and fix the code while you stay in charge and steer.',
                    'Put what you built online so your team can actually use it &mdash; not just a demo.',
                ),
                'journey' => array(
                    array('Describe it', 'Tell Claude Code your app idea in plain English &mdash; no setup headaches.'),
                    array('Watch it build', 'Claude writes, runs and fixes the code while you steer the direction.'),
                    array('Shape it', 'Add features and polish through conversation, not syntax.'),
                    array('Ship it', 'Publish your finished tool online for your team to actually use.'),
                ),
            ),
            // WSQ Agentic AI Automation with n8n — webhooks + RAG -> real agentic apps.
            'TGS-2023035977' => array(
                // n8n brand pink/red.
                'accent' => array('#ea4b71', '#fdeaef', '#f7c9d5'),
                'logo'   => 'n8n',
                'hook' => 'Hands-on, practical agentic AI with n8n — build AI Agents wired to webhooks and HTTP requests that run real business tasks, no heavy coding.',
                'outcomes' => array(
                    'Build real AI Agents in class that decide and act on their own &mdash; not a chatbot that only replies.',
                    'Trigger a workflow from anything with webhooks &mdash; a form, a chat, an app, an incoming email.',
                    'Call any external service with HTTP Request nodes, so your agent works with the tools you already use.',
                    'Work through realistic use cases &mdash; lead capture, support replies, report generation &mdash; end to end.',
                    'Leave with working n8n workflows you can plug into your own tools the very next day.',
                ),
                // duration = 24h -> 3 days -> 6 journey steps (2 per day).
                'journey' => array(
                    array('Day 1 &middot; AM', 'Set up n8n and fire your first webhook from a form, chat or app.'),
                    array('Day 1 &middot; PM', 'Chain nodes into a working automation and watch it run on real data.'),
                    array('Day 2 &middot; AM', 'Pull in any external service with HTTP Request nodes.'),
                    array('Day 2 &middot; PM', 'Connect an LLM and build your first AI Agent that takes actions.'),
                    array('Day 3 &middot; AM', 'Build realistic use cases &mdash; lead capture, support replies, reports.'),
                    array('Day 3 &middot; PM', 'Deploy your agent and hand it a real task to run while you sleep.'),
                ),
            ),
            // WSQ Build Full Stack React Web App with Vibe Coding — real React, deployed.
            'TGS-2020505042' => array(
                // React brand cyan.
                'accent' => array('#0284c7', '#e0f2fe', '#bae6fd'),
                'logo'   => 'React',
                'hook' => 'Go from zero to a deployed React web app in two days — with "vibe coding" you describe each feature and build real, professional React the modern way.',
                'outcomes' => array(
                    'Build real React components and reuse them like Lego blocks &mdash; the core skill every React job asks for.',
                    'Master useState and useEffect (React Hooks) so your app reacts to clicks, forms and live data.',
                    'Fetch and show live data from an API &mdash; the exact pattern behind dashboards, feeds and admin panels.',
                    'Add routing so your app has real, shareable pages instead of one giant screen.',
                    'Deploy your finished app to a live URL you can send an employer the very same day.',
                ),
                'journey' => array(
                    array('Day 1 &middot; AM', 'Set up React and ship your first live, reusable component.'),
                    array('Day 1 &middot; PM', 'Add state with Hooks so the UI responds to the user.'),
                    array('Day 2 &middot; AM', 'Pull in live API data and route between real pages.'),
                    array('Day 2 &middot; PM', 'Style, polish and deploy your app to a public URL.'),
                ),
            ),
        );
    }

    /**
     * Outcome-framed "what you'll walk out able to do" lines for the flyer funnel.
     * Each is a benefit the reader can picture, in plain English — NEVER a verbatim
     * lift of the syllabus, and NEVER the same generic lines on every flyer:
     *   1. curated flagship voice (best), else
     *   2. this course's OWN topics reframed into varied benefit lines, else
     *   3. a benefit-led generic frame (only when a course has no parseable topics).
     */
    protected function courseOutcomes($sku, $name, $topics = array())
    {
        $curated = $this->_mergedPitch();
        $key = trim((string) $sku);
        if (isset($curated[$key]['outcomes']) && !empty($curated[$key]['outcomes'])) {
            return $curated[$key]['outcomes'];
        }

        // Reframe THIS course's topics — rotating frames so lines vary, and the
        // topic text is escaped (frames carry the only intentional entities).
        $frames = array(
            'Get properly hands-on with %s &mdash; you build it in class, not just watch a demo.',
            'Put %s to work on real scenarios in class, so it actually sticks.',
            'Walk out able to apply %s to your own projects the very next day.',
            'Go from &ldquo;heard of %s&rdquo; to &ldquo;done it&rdquo; in a single day.',
            'Turn %s from a buzzword into a skill you can show your manager.',
        );
        $h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $lines = array();
        foreach (array_slice($topics, 0, 4) as $i => $t) {
            $lines[] = sprintf($frames[$i % count($frames)], $h($t));
        }
        if (count($lines) >= 3) {
            return $lines;
        }

        // Last resort — no usable topics. Still benefit-led (not the raw syllabus).
        return array(
            'Start from zero &mdash; no prior experience assumed, we build up from the basics.',
            'Learn by doing from hour one &mdash; hands-on practice, not slides you forget by Friday.',
            'Build something real in class you can put to work the very next day.',
            'Walk out with the confidence, the workflow and a project to keep going on your own.',
        );
    }

    /**
     * Persuasive hook line for the flyer hero. Curated flagship voice wins;
     * otherwise the course's own catalog blurb (already course-specific).
     */
    protected function courseHook($sku, $blurb)
    {
        $curated = $this->_mergedPitch();
        $key = trim((string) $sku);
        return !empty($curated[$key]['hook']) ? $curated[$key]['hook'] : (string) $blurb;
    }

    /**
     * The "your learning journey" steps — [label, what-you-do] pairs the flyer shows
     * as a numbered timeline so the reader can picture the class. AI-generated /
     * curated per SKU (via _mergedPitch), else derived from THIS course's own topics,
     * else a minimal generic arc. Never a verbatim syllabus dump.
     */
    protected function courseJourney($sku, $topics = array())
    {
        $curated = $this->_mergedPitch();
        $key = trim((string) $sku);
        if (!empty($curated[$key]['journey']) && is_array($curated[$key]['journey'])) {
            return $curated[$key]['journey'];
        }
        $h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $steps = array();
        foreach (array_slice($topics, 0, 4) as $i => $t) {
            $steps[] = array('Step ' . ($i + 1), 'Get hands-on with ' . $h($t) . '.');
        }
        return $steps; // empty if no topics — the render simply omits the section
    }

    /**
     * Parse the course-page topic titles (the `<h3 class="course-topic-h3">Topic N:
     * Title</h3>` structure) into short, clean noun phrases — the raw material the
     * outcome frames reshape into benefits. Strips the "Topic N:" prefix and common
     * filler openers so a frame reads naturally ("hands-on with Prompt Engineering",
     * not "hands-on with Introduction to Prompt Engineering").
     */
    protected function parseTopics($desc)
    {
        $topics = array();
        if ($desc !== '' && preg_match_all('#<h3[^>]*>(.*?)</h3>#is', $desc, $m)) {
            foreach ($m[1] as $t) {
                $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $t = trim(preg_replace('/^\s*Topic\s*\d+\s*[:.\-\x{2013}]?\s*/iu', '', $t));
                $t = trim(preg_replace('/^(Introduction to|Intro to|Getting Started with|Overview of|Understanding|Basics of|Fundamentals of|Working with)\s+/iu', '', $t));
                $t = preg_replace('/\s+/u', ' ', $t);
                if ($t !== '' && function_exists('mb_strlen') && mb_strlen($t) >= 3 && mb_strlen($t) <= 48) {
                    $topics[] = $t;
                }
            }
        }
        return $topics;
    }

    /**
     * URL of the hosted QR image for this course. Preferred: a static PNG on
     * Cloudflare R2 (generated here, uploaded once, key derived from the course
     * URL so preview / reviewer email / blast all embed the identical URL).
     * Fallback: the same-origin dynamic route.
     */
    public function qrUrl($courseUrl)
    {
        $cacheKey = 'MMD_FLYER_QR_R2_' . md5($courseUrl);
        $cache    = Mage::app()->getCache();
        $cached   = $cache ? $cache->load($cacheKey) : false;
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        try {
            // Same QR options as IndexController::qrAction() — ECC_H, 4-module
            // quiet zone, pure black — proven scannable in the sent flyers.
            $opt = new \chillerlan\QRCode\QROptions(array(
                'outputType'       => \chillerlan\QRCode\QRCode::OUTPUT_IMAGE_PNG,
                'eccLevel'         => \chillerlan\QRCode\QRCode::ECC_H,
                'scale'            => 10,
                'quietzoneSize'    => 4,
                'imageBase64'      => false,
                'imageTransparent' => false,
            ));
            $png = (new \chillerlan\QRCode\QRCode($opt))->render($courseUrl);
            if (is_string($png) && $png !== '') {
                $res = Mage::helper('mmd_courseimage/r2')
                    ->putObject('newsletter/qr/' . md5($courseUrl) . '.png', $png, 'image/png');
                if ($cache) {
                    $cache->save($res['url'], $cacheKey, array(), 30 * 86400);
                }
                return $res['url'];
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
        $base = rtrim(Mage::getStoreConfig('web/unsecure/base_url'), '/');
        return $base . '/newsletter-review/index/qr/u/' . rawurlencode(base64_encode($courseUrl));
    }

    /**
     * Full flyer HTML for one course. $mode = 'email' (table-safe, hosted QR) or
     * 'preview' (same markup — email clients degrade gracefully).
     */
    public function render($productId, $prefDate = null)
    {
        $c = $this->courseData($productId, $prefDate);
        if (!$c) {
            return '';
        }
        $h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
        $price   = number_format($c['price'], 0);
        $qr      = $this->qrUrl($c['url']);
        $host    = preg_replace('#^www\.#', '', (string) parse_url(rtrim(Mage::getStoreConfig('web/unsecure/base_url'), '/'), PHP_URL_HOST));
        $duration = $c['duration'] ? $h($c['duration']) . ' hrs' : '1 day &middot; 8 hrs';
        $sans    = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
        $mono    = "ui-monospace,Menlo,Consolas,monospace";
        // Per-course accent (default blue; flagship courses override — see _curatedPitch).
        $accent   = isset($c['accent'])    ? $c['accent']    : '#2563eb';
        $accentBg = isset($c['accent_bg']) ? $c['accent_bg'] : '#eaf0fe';
        $accentBr = isset($c['accent_br']) ? $c['accent_br'] : '#c7d7fe';
        // Dark surfaces retint with the scheme; defaults are the original blues.
        $ink     = isset($c['ink'])      ? $c['ink']      : '#0a1020';
        $inkSoft = isset($c['ink_soft']) ? $c['ink_soft'] : '#12203f';
        $inkBr   = isset($c['ink_br'])   ? $c['ink_br']   : '#22345c';
        $eyebrow = isset($c['eyebrow'])  ? $c['eyebrow']  : '#22d3ee';

        // Brand bar, fee, lead magnet and footer follow THIS site — SG keeps its
        // original markup; a partner (MY/GH) never shows Singapore branding.
        $cc      = Mage::helper('mmd_marketing/blastguard')->siteCountry();
        $partner = $cc !== 'SG';
        $brandHtml = 'Tertiary Courses <b style="font-weight:800;">Singapore</b>';
        $pill      = 'WSQ &middot; SkillsFuture Funded';
        $cur       = 'S$';
        // Real links in a light colour: a mail app turns a bare address, phone or
        // email into its own dark blue link, unreadable on the dark bands (2026-12-25).
        $darkLink  = function ($href, $text) use ($h) {
            return '<a href="' . $h($href) . '" style="color:#dbe6ff;text-decoration:underline;"><span style="color:#dbe6ff;">' . $h($text) . '</span></a>';
        };
        $telLink   = function ($no) use ($darkLink) { return $darkLink('tel:' . preg_replace('/[^0-9+]/', '', (string) $no), $no); };
        $taxHtml   = '<small style="font:600 11px ' . $sans . ';color:#7c8aa3;margin-left:2px;">+GST</small>';
        $footHtml  = 'Tertiary Infotech Academy Pte Ltd &middot; UEN 201200696W<br>' . $telLink('+65 6100 0613') . ' &middot; ' . $darkLink('mailto:enquiry@tertiaryinfotech.com', 'enquiry@tertiaryinfotech.com');
        if ($partner) {
            $brand     = $this->_brandName();
            $brandHtml = preg_replace('/(\S+)$/', '<b style="font-weight:800;">$1</b>', $h($brand));
            $pill      = $cc === 'MY' ? 'HRD Corp Claimable' : 'Hands-on &middot; Instructor-led';
            $curCode   = (string) Mage::getStoreConfig('currency/options/base', Mage::app()->getDefaultStoreView());
            $curMap    = array('MYR' => 'RM', 'GHS' => 'GH&#8373;', 'USD' => 'US$', 'SGD' => 'S$');
            $cur       = isset($curMap[$curCode]) ? $curMap[$curCode] : $h($curCode) . ' ';
            $taxHtml   = '';
            $phone     = trim((string) Mage::getStoreConfig('general/store_information/phone'));
            $mail      = trim((string) Mage::getStoreConfig('trans_email/ident_general/email'));
            $footHtml  = $h($brand) . '<br>' . ($phone !== '' ? $telLink($phone) : '')
                . ' &middot; ' . ($mail !== '' ? $darkLink('mailto:' . $mail, $mail) : '');
        }

        // Persuasive hook — real per-course marketing copy. Flagship SKUs get a
        // curated angle (kept in one place with the outcomes); everything else uses
        // the first ~2 sentences of the course blurb, NOT the factual syllabus.
        $hook = $this->courseHook($c['sku'], (string) $c['blurb']);
        if (function_exists('mb_strlen') && mb_strlen($hook) > 210) {
            $cut = mb_substr($hook, 0, 210);
            $lastDot = mb_strrpos($cut, '. ');
            $hook = ($lastDot !== false && $lastDot > 90) ? mb_substr($cut, 0, $lastDot + 1) : rtrim($cut, " ,;:") . '&hellip;';
        }

        // ---- FUNNEL: the offer, stated in the hero ---------------------------------
        // Price-drop strip (anchor -> nett -> S$0) shown right under the headline so
        // the value story lands before anything else. WSQ-only; numbers match the
        // detailed breakdown card below.
        $feeF = (float) $c['price'];
        $offerHtml = '';
        if ($c['is_wsq'] && $feeF > 0) {
            $gstF  = $feeF * 0.09;
            $n40   = ($feeF - $feeF * 0.70) + $gstF;
            $offerHtml = '<table role="presentation" width="100%" style="margin-top:18px;"><tr>'
                . '<td class="fl-stack" style="padding:0 10px 6px 0;"><span style="font:600 13.5px ' . $sans . ';color:#8fa1c6;"><s>S$' . number_format($feeF + $gstF, 0) . ' w/GST</s></span></td>'
                . '<td class="fl-stack" style="padding:0 10px 6px 0;"><span style="display:inline-block;font:800 15px ' . $sans . ';color:#fff;background:' . $accent . ';padding:7px 13px;border-radius:999px;white-space:nowrap;">S$' . number_format($n40, 0) . ' nett &middot; age 40+</span></td>'
                . '<td class="fl-stack" style="padding-bottom:6px;"><span style="font:700 12.5px ' . $sans . ';color:' . $eyebrow . ';">as low as S$0 with SkillsFuture Credit</span></td>'
                . '</tr></table>';
        }

        // ---- FUNNEL: value stack — outcome-framed "what you'll walk out able to do" -
        // Benefit lines the reader can picture, not the course-page syllabus. See
        // courseOutcomes(): curated per flagship SKU, benefit-led generic fallback.
        $learnHtml = '';
        if (!empty($c['outcomes'])) {
            $lrows = '';
            foreach ($c['outcomes'] as $line) {
                $lrows .= '<tr>'
                    . '<td width="24" valign="top" style="padding:0 12px 13px 0;"><span style="display:inline-block;width:20px;height:20px;line-height:20px;text-align:center;border-radius:999px;background:#e6edff;color:#1d4ed8;font:800 12px ' . $sans . ';">&#10003;</span></td>'
                    . '<td style="font:600 14px/1.5 ' . $sans . ';color:#0a1020;padding-bottom:13px;">' . $line . '</td>'
                    . '</tr>';
            }
            // The closing half ("and an app you actually built") only fits a
            // build-an-app course; a video / design / management course walks out
            // with something else entirely. Curated `cert_tail` overrides it per SKU.
            $tail = trim((string) $c['cert_tail']) !== '' ? $c['cert_tail'] : 'something you actually built';
            $cert = $c['is_wsq']
                ? 'Finish the course and walk away with a <b style="color:#0a1020;">WSQ Statement of Attainment</b> &mdash; and ' . $tail . '.'
                : 'Finish the course and walk away with a certificate &mdash; and ' . $tail . '.';
            $learnHtml = '<tr><td style="padding:24px 30px 8px;">'
                . '<div style="font:800 13px ' . $sans . ';text-transform:uppercase;letter-spacing:.8px;color:' . $accent . ';margin-bottom:16px;">What you&rsquo;ll walk out able to do</div>'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $lrows . '</table>'
                . '<div style="font:600 12.5px ' . $sans . ';color:#42506a;margin-top:2px;">' . $cert . '</div>'
                . '</td></tr>';
        }

        // ---- FUNNEL: the learning journey — a numbered timeline of the class so the
        // reader can picture exactly what they'll do/build (concrete beats abstract).
        $journeyHtml = '';
        if (!empty($c['journey']) && is_array($c['journey'])) {
            $jrows = '';
            $n = count($c['journey']);
            foreach (array_values($c['journey']) as $i => $step) {
                $label = is_array($step) ? (isset($step[0]) ? $step[0] : '') : '';
                $doit  = is_array($step) ? (isset($step[1]) ? $step[1] : '') : (string) $step;
                if ($doit === '') { continue; }
                $line = ($i < $n - 1)
                    ? 'border-left:2px solid ' . $accentBr . ';'
                    : 'border-left:2px solid transparent;';
                $jrows .= '<tr>'
                    . '<td width="30" valign="top" style="padding:0 14px 0 0;">'
                    .   '<div style="' . $line . 'padding-bottom:18px;position:relative;">'
                    .     '<span style="display:inline-block;width:26px;height:26px;line-height:26px;text-align:center;border-radius:999px;background:' . $accent . ';color:#fff;font:800 12px ' . $sans . ';margin-left:-14px;">' . ($i + 1) . '</span>'
                    .   '</div>'
                    . '</td>'
                    . '<td valign="top" style="padding-bottom:18px;">'
                    .   ($label !== '' ? '<div style="font:800 11px ' . $sans . ';letter-spacing:.6px;text-transform:uppercase;color:' . $accent . ';margin-bottom:3px;">' . $label . '</div>' : '')
                    .   '<div style="font:600 14px/1.5 ' . $sans . ';color:#0a1020;">' . $doit . '</div>'
                    . '</td>'
                    . '</tr>';
            }
            if ($jrows !== '') {
                $journeyHtml = '<tr><td style="padding:20px 30px 4px;">'
                    . '<div style="font:800 13px ' . $sans . ';text-transform:uppercase;letter-spacing:.8px;color:' . $accent . ';margin-bottom:16px;">Your learning journey</div>'
                    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $jrows . '</table>'
                    . '</td></tr>';
            }
        }

        // ---- FUNNEL: friction-killer — how the funding works, in 3 steps -----------
        $stepsHtml = '';
        if ($c['is_wsq']) {
            $steps = array(
                array('1', 'Pick a date &amp; register', 'Reserve your seat on the course page in 2 minutes.'),
                array('2', 'Funding applied up front', 'Pay only the nett fee &mdash; WSQ funding is deducted at registration.'),
                array('3', 'Offset the rest', 'Use your SkillsFuture Credit for the balance &mdash; down to S$0 cash.'),
            );
            $srow = '';
            foreach ($steps as $s) {
                $srow .= '<td width="33%" valign="top" class="fl-stack" style="padding:0 12px 0 0;">'
                    . '<div style="font:800 12px ' . $sans . ';color:#fff;background:' . $accent . ';width:22px;height:22px;line-height:22px;text-align:center;border-radius:999px;">' . $s[0] . '</div>'
                    . '<div style="font:800 13.5px ' . $sans . ';color:#0a1020;margin-top:8px;">' . $s[1] . '</div>'
                    . '<div style="font:400 12.5px/1.5 ' . $sans . ';color:#42506a;margin-top:4px;">' . $s[2] . '</div>'
                    . '</td>';
            }
            $stepsHtml = '<tr><td style="padding:20px 30px 6px;">'
                . '<div style="font:800 13px ' . $sans . ';text-transform:uppercase;letter-spacing:.8px;color:' . $accent . ';margin-bottom:14px;">How your funding works</div>'
                . '<table role="presentation" width="100%"><tr>' . $srow . '</tr></table>'
                . '</td></tr>';
        }

        $badgeColors = array(
            'WSQ'=>'#1d4ed8;#e6edff','SkillsFuture Credit'=>'#a15c00;#fdf0da','PSEA'=>'#0e7490;#dcf5fb',
            'UTAP'=>'#7c3aed;#efe7fe','SFEC'=>'#047857;#d8f5e7','MCES'=>'#b91c1c;#fde5e5',
            'Absentee Payroll'=>'#475569;#eef2f7','IBF'=>'#1d4ed8;#e6edff','HRDF'=>'#a15c00;#fdf0da',
        );
        // "6 Months Free AI Subscription" bonus band — violet/pink to echo the
        // storefront perk card, and deliberately OUTSIDE the funding badge strip so a
        // free perk is never mistaken for a government subsidy.
        $aiToolsHtml = '';
        if (!empty($c['ai_tools'])) {
            $aiToolsHtml = '<tr><td style="padding:16px 30px 4px;">'
                . '<table role="presentation" width="100%" style="background:#faf0ff;border:1px solid #e9ccfa;border-radius:12px;"><tr>'
                . '<td style="padding:16px 18px;">'
                .   '<div style="font:800 11px ' . $sans . ';text-transform:uppercase;letter-spacing:.9px;color:#8b2fc9;">Included with this course</div>'
                .   '<div style="font:800 17px ' . $sans . ';color:#4a1063;margin-top:7px;">6 Months Free AI Subscription</div>'
                .   '<div style="font:400 13px/1.55 ' . $sans . ';color:#5b4a68;margin-top:6px;">A six-month premium AI subscription at no extra cost &mdash; so you can keep building your agents long after class ends.</div>'
                    // Eligibility is a real restriction, so it is stated on the perk
                    // itself rather than buried in small print elsewhere.
                .   '<div style="font:700 12px/1.5 ' . $sans . ';color:#8b2fc9;margin-top:9px;">Open to Singaporeans only.</div>'
                . '</td></tr></table>'
                . '</td></tr>';
        }

        // ---- Social proof (on request): real rating, review count, popularity and
        // learner quotes — placed straight after the facts strip so trust lands
        // before the value stack. Every number is live data; a zero is omitted.
        $proofHtml = '';
        $heroProof = '';
        $pf = isset($c['proof']) && is_array($c['proof']) ? $c['proof'] : null;
        if ($pf) {
            // Which elements show is per-SKU instruction data (social_proof flags);
            // a legacy `true` means every element.
            $on = function ($k) use ($c) {
                $f = isset($c['proof_flags']) ? $c['proof_flags'] : true;
                return !is_array($f) || !empty($f[$k]);
            };
            $tiles = array();
            $heroBits = array();
            $small = function ($t) use ($sans) { return '<small style="font:700 13px ' . $sans . ';color:#7c8aa3;">' . $t . '</small>'; };
            if ($pf['reviews'] > 0 && $pf['rating'] > 0) {
                if ($on('rating')) {
                    $tiles[] = array(number_format($pf['rating'], 1) . $small('/5'), '&#9733;&#9733;&#9733;&#9733;&#9733; Learner rating');
                    $heroBits[] = '<span style="color:#ffffff;">' . number_format($pf['rating'], 1) . '/5</span> <span style="color:#b7c4e0;font-weight:600;">from ' . number_format($pf['reviews']) . ' learner reviews</span>';
                }
                if ($on('reviews')) { $tiles[] = array(number_format($pf['reviews']), 'Learner reviews'); }
            }
            if ($on('sf_rating') && !empty($pf['sf'])) {
                $tiles[] = array(number_format((float) $pf['sf']['rating'], 1) . $small('/5'),
                    'TRAQOM rating (MySkillsFuture)' . (!empty($pf['sf']['ratings']) ? ' &middot; ' . number_format((int) $pf['sf']['ratings']) . ' ratings' : ''));
                $heroBits[] = '<span style="color:#ffffff;">' . number_format((float) $pf['sf']['rating'], 1) . '/5</span> <span style="color:#b7c4e0;font-weight:600;">TRAQOM rating on MySkillsFuture'
                    . (!empty($pf['sf']['ratings']) ? ' (' . number_format((int) $pf['sf']['ratings']) . ' ratings)' : '') . '</span>';
            }
            if ($heroBits) {
                $heroProof = '<div style="margin-top:14px;font:700 13px ' . $sans . ';color:#fbbf24;">&#9733;&#9733;&#9733;&#9733;&#9733; ' . implode(' <span style="color:#5b6b8c;">&middot;</span> ', $heroBits) . '</div>';
            }
            if ($on('enrolled') && $pf['enrolled'] >= 20) { $tiles[] = array(number_format($pf['enrolled']), 'Learners enrolled'); }
            if ($on('views') && $pf['views'] >= 100)      { $tiles[] = array(number_format($pf['views']), 'Course page views'); }
            $tHtml = '';
            $w = $tiles ? floor(100 / count($tiles)) : 25;
            foreach ($tiles as $t) {
                $tHtml .= '<td width="' . $w . '%" class="fl-stack" valign="top" style="padding:0 8px 8px 0;">'
                    . '<table role="presentation" width="100%" style="background:' . $accentBg . ';border:1px solid ' . $accentBr . ';border-radius:12px;"><tr><td style="padding:13px 14px;">'
                    . '<div style="font:800 22px ' . $sans . ';color:#0a1020;">' . $t[0] . '</div>'
                    . '<div style="font:700 10.5px ' . $sans . ';letter-spacing:.5px;text-transform:uppercase;color:' . $accent . ';margin-top:4px;">' . $t[1] . '</div>'
                    . '</td></tr></table></td>';
            }
            $qHtml = '';
            foreach ($on('quotes') ? $pf['quotes'] : array() as $q) {
                $qHtml .= '<tr><td style="padding:0 0 10px;">'
                    . '<table role="presentation" width="100%" style="background:#f8fafc;border-left:3px solid ' . $accent . ';border-radius:8px;"><tr><td style="padding:13px 16px;">'
                    . '<div style="font:400 14px/1.55 ' . $sans . ';color:#0a1020;font-style:italic;">&ldquo;' . $h($q['text']) . '&rdquo;</div>'
                    . '<div style="font:700 12px ' . $sans . ';color:#42506a;margin-top:7px;"><span style="color:#f59e0b;">&#9733;&#9733;&#9733;&#9733;&#9733;</span> &nbsp;' . $h($q['who']) . ' &middot; verified learner</div>'
                    . '</td></tr></table></td></tr>';
            }
            if ($tHtml !== '' || $qHtml !== '') {
                $proofHtml = '<tr><td style="padding:24px 30px 6px;">'
                    . '<div style="font:800 13px ' . $sans . ';text-transform:uppercase;letter-spacing:.8px;color:' . $accent . ';margin-bottom:14px;">Why learners pick this course</div>'
                    . ($tHtml !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $tHtml . '</tr></table>' : '')
                    . ($qHtml !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px;">' . $qHtml . '</table>' : '')
                    . '</td></tr>';
            }
        }

        // ---- Meet your trainer (stored profile; only when a brief asked for it) ----
        $trainerHtml = '';
        $tr = isset($c['trainer']) && is_array($c['trainer']) ? $c['trainer'] : null;
        if ($tr) {
            $initials = '';
            foreach (preg_split('/\s+/u', trim(preg_replace('/^(Dr|Mr|Ms|Mrs|Prof)\.?\s+/i', '', (string) $tr['name']))) as $w) {
                if (mb_strlen($initials) < 2 && $w !== '') { $initials .= mb_strtoupper(mb_substr($w, 0, 1)); }
            }
            $chips = '';
            foreach ((array) (isset($tr['credentials']) ? $tr['credentials'] : array()) as $cr) {
                $chips .= '<span style="display:inline-block;font:700 11.5px/1 ' . $sans . ';color:' . $accent . ';background:' . $accentBg . ';border:1px solid ' . $accentBr . ';padding:6px 10px;border-radius:999px;margin:0 6px 6px 0;">&#10003; ' . $h($cr) . '</span>';
            }
            // Headshot: an absolute https URL, or a path under this site's media/ (e.g.
            // wysiwyg/trainers/alfred-ang.jpg, committed so it ships in the image).
            $photo = isset($tr['photo']) ? trim((string) $tr['photo']) : '';
            if ($photo !== '' && !preg_match('#^https://#', $photo)) {
                $photo = Mage::getBaseUrl(Mage_Core_Model_Store::URL_TYPE_MEDIA, true) . ltrim($photo, '/');
            }
            $links = '';
            foreach (array('linkedin' => 'LinkedIn profile', 'github' => 'GitHub repositories') as $k => $label) {
                if (!empty($tr[$k]) && preg_match('#^https://#', (string) $tr[$k])) {
                    $links .= '<a href="' . $h($tr[$k]) . '" style="display:inline-block;margin:4px 8px 0 0;background:#ffffff;color:#0a1020;text-decoration:none;font:700 13px ' . $sans . ';padding:9px 15px;border-radius:9px;border:1.5px solid #d7e0ee;">' . $label . ' &rarr;</a>';
                }
            }
            $trainerHtml = '<tr><td style="padding:22px 30px 6px;">'
                . '<div style="font:800 13px ' . $sans . ';text-transform:uppercase;letter-spacing:.8px;color:' . $accent . ';margin-bottom:14px;">Meet your trainer</div>'
                . '<table role="presentation" width="100%" style="background:#f8fafc;border:1px solid #e4e9f0;border-radius:14px;"><tr>'
                .   '<td width="' . ($photo ? 100 : 74) . '" valign="top" style="padding:18px 0 18px 18px;">'
                .     ($photo
                        ? '<img src="' . $h($photo) . '" width="80" height="80" alt="' . $h($tr['name']) . '" style="display:block;width:80px;height:80px;border-radius:50%;border:0;">'
                        : '<div style="width:56px;height:56px;line-height:56px;text-align:center;border-radius:50%;background:' . $ink . ';color:#ffffff;font:800 20px/56px ' . $sans . ';">' . $h($initials) . '</div>')
                .   '</td>'
                .   '<td valign="top" style="padding:18px 18px 16px 14px;">'
                .     '<div style="font:800 18px ' . $sans . ';color:#0a1020;">' . $h($tr['name']) . '</div>'
                .     (!empty($tr['title']) ? '<div style="font:600 13px ' . $sans . ';color:#42506a;margin-top:3px;">' . $h($tr['title']) . '</div>' : '')
                .     ($chips !== '' ? '<div style="margin-top:12px;">' . $chips . '</div>' : '')
                .     (!empty($tr['bio']) ? '<div style="font:400 13.5px/1.55 ' . $sans . ';color:#42506a;margin-top:6px;">' . $h($tr['bio']) . '</div>' : '')
                .     ($links !== '' ? '<div style="margin-top:10px;">' . $links . '</div>' : '')
                .   '</td>'
                . '</tr></table></td></tr>';
        }

        $badgesHtml = '';
        foreach ($c['badges'] as $b) {
            list($fg,$bg) = array_pad(explode(';', isset($badgeColors[$b]) ? $badgeColors[$b] : '#475569;#eef2f7'), 2, '#eef2f7');
            $badgesHtml .= '<td class="fl-badge" style="padding:0 8px 8px 0;"><span style="display:inline-block;font:700 11.5px/1 ' . $sans . ';color:' . $fg . ';background:' . $bg . ';padding:6px 11px;border-radius:999px;">' . $h($b) . '</span></td>';
        }

        // ---- Next intakes (upcoming class dates) ----------------------------------
        $scheduleHtml = '';
        if (!empty($c['runs'])) {
            $rowsHtml = '';
            foreach ($c['runs'] as $rn) {
                $ts = strtotime((string) $rn['course_start_date']);
                if (!$ts) { continue; }
                $dateTxt = date('D, j M Y', $ts);
                $timeTxt = !empty($rn['course_start_time']) ? date('g:ia', strtotime((string) $rn['course_start_time'])) : '';
                $rowsHtml .= '<td style="padding:0 10px 0 0;"><table role="presentation" style="background:#eef2f7;border:1px solid #d7e0ee;border-radius:10px;"><tr><td style="padding:10px 14px;">'
                    . '<div style="font:800 14px ' . $sans . ';color:#0a1020;">' . $h($dateTxt) . '</div>'
                    . ($timeTxt ? '<div style="font:600 11.5px ' . $sans . ';color:#7c8aa3;margin-top:2px;">' . $h($timeTxt) . '</div>' : '')
                    . '</td></tr></table></td>';
            }
            if ($rowsHtml) {
                $scheduleHtml = '<tr><td style="padding:16px 30px 4px;">'
                    . '<div style="font:800 13px ' . $sans . ';text-transform:uppercase;letter-spacing:.8px;color:' . $accent . ';margin-bottom:12px;">Upcoming intakes &mdash; seats filling</div>'
                    . '<table role="presentation"><tr>' . $rowsHtml . '</tr></table></td></tr>';
            }
        }

        // ---- Fee-after-funding breakdown (WSQ only) — the appealing money story -----
        // GST 9% settles on the full list price (CLAUDE.md). WSQ funding: baseline 50%,
        // + MCES 20% = 70% for Singaporeans aged 40+. SkillsFuture Credit covers the rest.
        $fundingHtml = '';
        $fee = (float) $c['price'];
        if ($c['is_wsq'] && $fee > 0) {
            $gst   = $fee * 0.09;
            $sub70 = $fee * 0.70;   // MCES, age 40+
            $net40 = ($fee - $sub70) + $gst;   // nett payable, 40+
            $net50 = ($fee - $fee * 0.50) + $gst; // nett payable, below 40
            $m = function ($n) { return 'S$' . number_format($n, 2); };
            $frow = function ($label, $val, $strong = false) use ($sans) {
                $c1 = $strong ? '#eaf0ff' : '#aebbd8';
                $c2 = $strong ? '#ffffff' : '#eaf0ff';
                $fw = $strong ? '800' : '400';
                return '<tr>'
                    . '<td style="padding:5px 0;font:' . $fw . ' 13.5px ' . $sans . ';color:' . $c1 . ';">' . $label . '</td>'
                    . '<td align="right" style="padding:5px 0;font:' . $fw . ' 13.5px ' . $sans . ';color:' . $c2 . ';">' . $val . '</td>'
                    . '</tr>';
            };
            $fundingHtml = '<tr><td style="padding:8px 30px 18px;">'
                . '<table role="presentation" width="100%" style="background:' . $ink . ';border-radius:14px;"><tr><td style="padding:20px 22px;">'
                . '<div style="font:800 10.5px ' . $sans . ';letter-spacing:1.2px;text-transform:uppercase;color:' . $eyebrow . ';margin-bottom:14px;">Your fee after funding &mdash; Singaporeans aged 40+</div>'
                . '<table role="presentation" width="100%" style="border-collapse:collapse;">'
                . $frow('Full course fee', $m($fee))
                . $frow('GST (9%)', '+ ' . $m($gst))
                . $frow('Less WSQ funding (70%, MCES)', '&minus; ' . $m($sub70))
                . '<tr><td colspan="2" style="border-top:1px solid #22345c;padding-top:4px;"></td></tr>'
                . $frow('Nett payable (age 40+)', $m($net40), true)
                . '</table>'
                . '<div style="margin-top:14px;background:' . $inkSoft . ';border:1px solid ' . $inkBr . ';border-radius:10px;padding:12px 14px;font:600 13px/1.5 ' . $sans . ';color:#7dd3fc;">Then claim the balance with your <b style="color:#fff;">SkillsFuture Credit</b> &mdash; pay as little as <b style="color:#fff;">S$0</b> out of pocket.</div>'
                . '<div style="margin-top:10px;font:400 11.5px ' . $sans . ';color:#8fa1c6;">Below age 40: 50% WSQ funding &rarr; nett payable ' . $m($net50) . '. Funding subject to eligibility.</div>'
                . '</td></tr></table></td></tr>';
        }

        // Lead magnet — the low-commitment offer that captures the not-yet-ready reader
        // (lead-magnets skill: SG's #1 hook is the SkillsFuture/WSQ funding check + syllabus).
        // Links to the course page enquiry form with a tag so the lead source is trackable.
        $leadUrl   = $c['url'] . (strpos($c['url'], '?') === false ? '?' : '&') . 'lead=funding';
        $fundLabel = $c['is_wsq'] ? 'SkillsFuture / WSQ funding' : ($cc === 'MY' ? 'HRD Corp claim' : 'funding');
        $leadHead  = 'Not ready to enrol? Check your ' . $fundLabel . ' first';
        $leadBody  = 'See exactly how much you can claim and get the full course syllabus emailed to you &mdash; free, in under a minute.';
        $leadBtn   = $cc === 'MY' ? 'Check my HRD Corp claim &amp; get the syllabus' : 'Check my funding &amp; get the syllabus';
        if ($partner && $cc !== 'MY') {
            // No funding scheme on this site — the lead magnet is the syllabus alone.
            $leadUrl  = $c['url'] . (strpos($c['url'], '?') === false ? '?' : '&') . 'lead=syllabus';
            $leadHead = 'Not ready to enrol? Get the full syllabus first';
            $leadBody = 'Get the full course syllabus emailed to you &mdash; free, in under a minute.';
            $leadBtn  = 'Email me the syllabus';
        }

        // NOTE: email-safe by design — solid colors only, no gradient-clip text or CSS
        // masks (they render invisible in Gmail/Outlook), HTML entities for punctuation so
        // it renders regardless of the client charset. This fragment is wrapped into a full
        // <html> document + unsubscribe link by Helper_Mailerlite before sending.
        // Responsive block — the ONE allowed <style> in the fragment. The flyer's
        // multi-column rows (offer strip, facts, funding steps, CTA+QR) have a
        // combined min-width around 500px and clip on phones; under 480px they
        // stack to a single column. Modern mobile clients (Gmail apps, iOS Mail)
        // honour embedded media queries; clients that strip it just show the
        // desktop layout, which is the safe fallback.
        return '<!-- Agentic flyer -->'
        . '<style>@media only screen and (max-width:480px){'
        .   '.fl-hero{padding:26px 20px 24px !important;}'
        .   '.fl-h1{font-size:24px !important;}'
        .   '.fl-stack{display:block !important;width:100% !important;box-sizing:border-box !important;padding-right:0 !important;}'
        .   '.fl-stack+.fl-stack{padding-top:12px !important;}'
        .   '.fl-fact{display:block !important;width:100% !important;box-sizing:border-box !important;border-right:0 !important;border-bottom:1px solid #e4e9f0;}'
        .   '.fl-qr{padding-top:18px !important;text-align:left !important;}'
        .   '.fl-badge{display:inline-block !important;}'
        . '}</style>'
        . '<div style="background:#eef2f7;padding:28px 12px;font-family:' . $sans . ';">'
        . '<table role="presentation" width="640" cellpadding="0" cellspacing="0" align="center" style="max-width:640px;width:100%;background:#ffffff;border:1px solid #e4e9f0;border-radius:20px;overflow:hidden;">'
        // brand bar (mark + name + funded pill)
        . '<tr><td style="padding:14px 22px;border-bottom:1px solid #e4e9f0;">'
        .   '<table role="presentation" width="100%"><tr>'
        .     '<td><table role="presentation"><tr>'
        .       '<td style="padding-right:10px;"><span style="display:inline-block;width:30px;height:30px;line-height:30px;text-align:center;border-radius:8px;background:' . $accent . ';color:#fff;font:800 16px ' . $sans . ';">T</span></td>'
        .       '<td style="font:600 15px ' . $sans . ';color:#0a1020;">' . $brandHtml . '</td>'
        .     '</tr></table></td>'
        .     '<td align="right"><span style="font:700 10.5px ' . $sans . ';letter-spacing:.9px;text-transform:uppercase;color:' . $accent . ';background:' . $accentBg . ';border:1px solid ' . $accentBr . ';padding:5px 10px;border-radius:999px;">' . $pill . '</span></td>'
        .   '</tr></table>'
        . '</td></tr>'
        // hero — headline, hook, the OFFER (price drop) and a first CTA: the funnel
        // opens with the full value story instead of burying the price at the bottom
        . '<tr><td class="fl-hero" style="background:' . $ink . ';padding:34px 30px 30px;">'
        .   (!empty($c['logo']) || !empty($c['ai_tools'])
                ? '<div style="margin-bottom:16px;">'
                  . (!empty($c['logo']) ? '<span style="display:inline-block;font:800 20px ' . $sans . ';color:' . $accent . ';background:#ffffff;padding:6px 13px;border-radius:9px;letter-spacing:-.5px;vertical-align:middle;">' . $h($c['logo']) . '</span>' : '')
                  // Free AI subscription called out in the HERO, beside the brand
                  // logo — the perk is a headline selling point, not just a band
                  // further down the flyer.
                  . (!empty($c['ai_tools']) ? '<span style="display:inline-block;font:800 12.5px ' . $sans . ';color:#ffffff;background:#8b2fc9;padding:8px 14px;border-radius:999px;letter-spacing:.2px;vertical-align:middle;margin-left:9px;">6 Months FREE AI Subscription &middot; SG only</span>' : '')
                  . '</div>'
                : '')
        .   '<div style="font:700 11px ' . $sans . ';letter-spacing:1.6px;text-transform:uppercase;color:' . $eyebrow . ';margin-bottom:14px;">Hands-on Workshop &middot; ' . ((int) (isset($c['days']) ? $c['days'] : 1)) . ' Day' . (((int) (isset($c['days']) ? $c['days'] : 1)) > 1 ? 's' : '') . ($c['is_wsq'] ? ' &middot; Up to 70% Funded' : '') . '</div>'
        .   '<h1 class="fl-h1" style="margin:0;font:800 31px/1.12 ' . $sans . ';color:#ffffff;letter-spacing:-.6px;">' . $h($c['name']) . '</h1>'
        .   ($hook ? '<div style="margin:16px 0 0;font:400 14.5px/1.55 ' . $sans . ';color:#b7c4e0;max-width:54ch;">' . htmlspecialchars($hook, ENT_QUOTES, 'UTF-8', false) . '</div>' : '') // no double-encode: a cut hook ends in &hellip;
        .   $offerHtml
        .   '<a href="' . $h($c['url']) . '" style="display:inline-block;margin-top:16px;background:' . $accent . ';color:#fff;text-decoration:none;font:700 14px ' . $sans . ';padding:12px 22px;border-radius:10px;">' . ($partner && $cc !== 'MY' ? 'Reserve my seat' : 'Claim my funded seat') . ' &rarr;</a>'
        .   $heroProof
        .   '<div style="margin-top:18px;font:400 12.5px ' . $mono . ';letter-spacing:1px;color:#9fb3d8;background:' . $inkSoft . ';border:1px solid ' . $inkBr . ';display:inline-block;padding:6px 12px;border-radius:8px;">' . $h($c['sku']) . '</div>'
        . '</td></tr>'
        // facts
        . '<tr><td style="background:#eef2f7;border-bottom:1px solid #e4e9f0;">'
        .   '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
        .     '<td width="33%" class="fl-fact" style="padding:16px 20px;border-right:1px solid #e4e9f0;"><div style="font:700 10.5px ' . $sans . ';letter-spacing:.8px;text-transform:uppercase;color:#7c8aa3;">Duration</div><div style="font:800 17px ' . $sans . ';color:#0a1020;margin-top:4px;">' . $duration . '</div></td>'
        .     '<td width="33%" class="fl-fact" style="padding:16px 20px;border-right:1px solid #e4e9f0;"><div style="font:700 10.5px ' . $sans . ';letter-spacing:.8px;text-transform:uppercase;color:#7c8aa3;">Format</div><div style="font:800 17px ' . $sans . ';color:#0a1020;margin-top:4px;">Classroom</div></td>'
        .     '<td width="34%" class="fl-fact" style="padding:16px 20px;"><div style="font:700 10.5px ' . $sans . ';letter-spacing:.8px;text-transform:uppercase;color:#7c8aa3;">Full Fee</div><div style="font:800 17px ' . $sans . ';color:#0a1020;margin-top:4px;">' . $cur . $price . $taxHtml . '</div></td>'
        .   '</tr></table>'
        . '</td></tr>'
        // social proof (only when a brief / change request asked for it)
        . $proofHtml
        // meet your trainer (only when a brief asked for it)
        . $trainerHtml
        // FUNNEL body: value stack -> learning journey -> urgency -> friction-killer
        . $learnHtml
        // the learning journey (numbered class timeline)
        . $journeyHtml
        // upcoming intakes (next 2 class dates)
        . $scheduleHtml
        // how funding works (3 steps)
        . $stepsHtml
        // fee-after-funding breakdown (WSQ)
        . $fundingHtml
        // 6-month free AI tools subscription (bonus, above the funding strip)
        . $aiToolsHtml
        // funding badges
        . ($badgesHtml ? '<tr><td style="padding:14px 30px 8px;"><div style="font:700 12px ' . $sans . ';text-transform:uppercase;letter-spacing:.7px;color:#7c8aa3;margin-bottom:12px;">Offset your fee with</div><table role="presentation"><tr>' . $badgesHtml . '</tr></table></td></tr>' : '')
        // CTA + QR
        . '<tr><td style="background:' . $ink . ';padding:26px 30px;">'
        .   '<table role="presentation" width="100%"><tr>'
        .     '<td valign="middle">'
        .       '<div style="font:700 10.5px ' . $sans . ';letter-spacing:1.2px;text-transform:uppercase;color:' . $eyebrow . ';">Seats are limited</div>'
        .       '<div style="font:800 22px ' . $sans . ';color:#fff;margin-top:6px;">Scan to register</div>'
        .       '<div style="font:400 13px/1.5 ' . $sans . ';color:#aebbd8;margin-top:8px;max-width:34ch;">Point your phone camera at the code, or visit the course page.</div>'
        .       '<a href="' . $h($c['url']) . '" style="display:inline-block;margin-top:16px;background:' . $accent . ';color:#fff;text-decoration:none;font:700 14px ' . $sans . ';padding:11px 20px;border-radius:10px;">Register now &rarr;</a>'
        .       '<div style="font:400 12px ' . $mono . ';color:#dbe6ff;margin-top:12px;">' . $darkLink($c['url'], $host) . '</div>'
        .     '</td>'
        .     '<td width="154" align="right" valign="middle" class="fl-stack fl-qr"><table role="presentation" style="background:#fff;border-radius:14px;"><tr><td style="padding:12px;" align="center"><img src="' . $h($qr) . '" width="130" height="130" alt="Scan to register" style="display:block;border-radius:6px;"><div style="font:400 10px ' . $mono . ';letter-spacing:.6px;color:#64748b;margin-top:8px;">' . $h($c['sku']) . '</div></td></tr></table></td>'
        .   '</tr></table>'
        . '</td></tr>'
        // lead magnet band — the funnel's fallback path for the not-yet-ready reader,
        // placed AFTER the primary CTA so it catches whoever didn't convert above
        . '<tr><td style="padding:18px 30px 22px;">'
        .   '<table role="presentation" width="100%" style="background:#eff4ff;border:1px solid ' . $accentBr . ';border-radius:14px;"><tr><td style="padding:20px 22px;">'
        .     '<div style="font:800 10.5px ' . $sans . ';letter-spacing:1.2px;text-transform:uppercase;color:' . $accent . ';">Free &middot; No obligation</div>'
        .     '<div style="font:800 18px/1.25 ' . $sans . ';color:#0a1020;margin-top:6px;">' . $leadHead . '</div>'
        .     '<div style="font:400 13.5px/1.55 ' . $sans . ';color:#42506a;margin-top:8px;max-width:56ch;">' . $leadBody . '</div>'
        .     '<a href="' . $h($leadUrl) . '" style="display:inline-block;margin-top:14px;background:#ffffff;color:#1d4ed8;text-decoration:none;font:700 13.5px ' . $sans . ';padding:10px 18px;border-radius:9px;border:1.5px solid ' . $accent . ';">' . $leadBtn . ' &rarr;</a>'
        .   '</td></tr></table>'
        . '</td></tr>'
        // footer (two lines, matches approved artifact)
        . '<tr><td style="background:' . $ink . ';padding:14px 22px;border-top:1px solid ' . $inkBr . ';font:400 11px/1.7 ' . $sans . ';color:#8593ad;">' . $footHtml . '</td></tr>'
        // HARD RULE (admin, 2026-07-04): EVERY flyer design carries the standard
        // MailerLite unsubscribe footer with the {$unsubscribe} merge tag, so the
        // preview, the approval email, and the blast all show the real footer.
        // Helper_Mailerlite::_wrapEmailHtml() keeps a safety net for non-flyer HTML
        // and refuses to send without it. Do not remove this row.
        . '<tr><td align="center" style="background:#eef2f7;padding:16px 14px;font:400 11px/1.6 ' . $sans . ';color:#8593ad;">'
        .   'You are receiving this because you subscribed to Tertiary Courses updates.<br>'
        .   '<a href="{$unsubscribe}" style="color:' . $accent . ';">Unsubscribe</a>'
        . '</td></tr>'
        . '</table></div>';
    }

    /** This site's brand (general/store_information/name), e.g. "Tertiary Courses Malaysia". */
    protected function _brandName()
    {
        return trim((string) Mage::getStoreConfig('general/store_information/name')) ?: 'Tertiary Courses Singapore';
    }

    /** Copy rule for a partner site's audience; '' on SG. */
    protected function _partnerAudienceRule()
    {
        $cc = Mage::helper('mmd_marketing/blastguard')->siteCountry();
        if ($cc === 'SG') { return ''; }
        return 'AUDIENCE: readers in ' . ($cc === 'MY' ? 'Malaysia' : ($cc === 'GH' ? 'Ghana' : $cc)) . '. NEVER mention Singapore, WSQ, SkillsFuture, SFEC, PSEA, IBF or any Singapore funding scheme.'
            . ($cc === 'MY' ? ' The course is HRD Corp claimable for eligible Malaysian employers.' : ' Do not mention any government funding or subsidy.');
    }
}

<?php
/**
 * Class folders on the site's Google Drive (user rule 2026-11-30).
 *
 * Every class gets a folder, and each folder holds the class's attendance
 * sheets (signed PDF + Excel workbook) and the photos trainers take in the
 * TC LMS app:
 *
 *   SG      "30 Tertiary Non-WSQ Projects" (sales@tertiarycourses.com.sg; also holds the courseware)
 *   MY, GH  "Tertiary MY Courses" / "Tertiary GH Courses" in the site account's My Drive
 *           (course runs and attendance only: all courseware lives on the SG Drive)
 *     └── <SKU>-<Course title>        the course folder (SG: the existing one, matched by SKU)
 *         └── Course Runs                             (user rule 2026-12-11)
 *             └── <YYYY-MM-DD>-<Trainer name>         (+ " <Class ID>" when two runs share both)
 *                 ├── Attendance
 *                 │   ├── Attendance-Sheet-<Class ID>.pdf
 *                 │   ├── Attendance_<Class ID>_all-sessions.xlsx
 *                 │   └── HRD-Corp-T3-01-Attendance-<Class ID>.pdf   (Malaysia only: the HRDF submission copy)
 *                 └── <Class ID> Photo <date time>.jpg ...
 *
 * A run folder is created only once the class is confirmed (a trainer is assigned and the
 * class is not cancelled) AND its first digital attendance or signature is taken (user
 * rule 2026-12-11); the every-minute cron Cron::classDriveOnAttendance does it.
 *
 * Attendance files live ONLY on Drive (user rule 2026-12-11): they are built in memory
 * and streamed up, never saved on the server. The run folder is renamed when the start
 * date or trainer changes; folders from the old "Classes/<date> <Class ID>" layout are
 * moved and renamed in place on their next sync.
 *
 * Auth: the site's domain-wide-delegated service account (mmd_email/google/sa_key,
 * impersonating mmd_email/google/user) with the Drive scope, as the Gmail sender
 * and Calendar sync use it; else a Drive refresh token saved at
 * mmd_mobileapi/class_drive/refresh_token (client id/secret from
 * mmd_mobileapi/class_drive/client_id|client_secret, else the Gmail ones).
 * No credential = the feature is off and the app hides the Class Photos section.
 *
 * Writes to Drive only on the production sites (www.tertiarycourses.com.*), so a
 * local copy of a production database never creates folders in production Drive;
 * mmd_mobileapi/class_drive/allow_local = 1 lifts that for a test root folder.
 * Kill switch: mmd_mobileapi/class_drive/enabled = 0.
 */
class MMD_MobileApi_Helper_ClassDrive extends Mage_Core_Helper_Abstract
{
    const SCOPE        = 'https://www.googleapis.com/auth/drive';
    const API          = 'https://www.googleapis.com/drive/v3';
    const UPLOAD       = 'https://www.googleapis.com/upload/drive/v3';
    const FOLDER_MIME  = 'application/vnd.google-apps.folder';
    const XLSX_MIME    = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    const CFG          = 'mmd_mobileapi/class_drive/';
    /** "30 Tertiary Non-WSQ Projects", owned by sales@tertiarycourses.com.sg. */
    const SG_ROOT      = '1lIlixMmwB4oQndhiMWIw_LEFgctopduP';
    const PARTNER_ROOT = 'Tertiary %s Courses';   // "Tertiary MY Courses", "Tertiary GH Courses"
    const RUNS         = 'Course Runs';
    const ATTENDANCE   = 'Attendance';
    const OLD_CLASSES  = 'Classes';      // the pre-2026-12-11 layout, emptied as runs move out
    const MAX_PHOTO    = 15728640;   // 15 MB decoded
    const PHOTO_SIDE   = 2400;       // longest side after re-encoding

    protected $_token;
    protected $_courseFolders;       // root folder's children, name => id, read once per request

    protected function _h()
    {
        return Mage::helper('mmd_mobileapi');
    }

    // ---- Switches ------------------------------------------------------------

    /** Credentials present and not switched off. */
    public function isEnabled()
    {
        if (Mage::getStoreConfig(self::CFG . 'enabled') === '0') {
            return false;
        }
        return $this->_saKey() !== null || Mage::helper('mmd_email/gmail')->hasServiceAccount() || $this->_refreshToken() !== '';
    }

    /** Production site, or a local copy explicitly allowed to write to a test root. */
    public function isLive()
    {
        if (Mage::getStoreConfigFlag(self::CFG . 'allow_local')) {
            return true;
        }
        $host = (string) parse_url((string) Mage::getStoreConfig('web/unsecure/base_url'), PHP_URL_HOST);
        return (bool) preg_match('/^www\.tertiarycourses\.com\.(sg|my|gh)$/', strtolower($host));
    }

    public function isActive()
    {
        return $this->isEnabled() && $this->isLive();
    }

    // ---- Class folder ----------------------------------------------------------

    /**
     * The course run's Drive folder id (<course>/Course Runs/<date>-<trainer>), creating it
     * when missing. A folder already on file keeps its id: it is renamed when the name is
     * stale (start date or trainer changed) and moved under Course Runs when it still sits
     * in the old Classes folder.
     */
    public function ensureClassFolder($runId)
    {
        $run = $this->_runRow($runId);
        if (!$run) {
            throw new Exception('Class not found.');
        }
        $row  = $this->_row($run['run_id']);
        $name = $this->classFolderName($run);
        $meta = $row && $row['folder_id'] !== '' ? $this->_meta($row['folder_id']) : null;
        if ($meta && $row['folder_name'] === $name) {
            return $row['folder_id'];
        }
        $runs = $this->_findOrCreateFolder($this->_courseFolder($run), self::RUNS);
        if ($meta) {
            $this->_moveRename($row['folder_id'], $meta, $runs, $name);
            $folder = $row['folder_id'];
        } else {
            $folder = $this->_findOrCreateFolder($runs, $name);
        }
        $this->_save($run['run_id'], array('folder_id' => $folder, 'folder_name' => $name, 'error' => null));
        return $folder;
    }

    /**
     * Confirmed class: a trainer is assigned (on the class, or through the TMS handover) and the
     * class is not cancelled; the same rule as the class page's "Confirmed" status.
     */
    public function isConfirmed(array $run)
    {
        $handover = Mage::helper('mmd_rolemanager/handover');
        $link = $handover->link((int) $run['run_id']);
        if ($link && !(int) $link['active']) {
            return false;
        }
        if (!empty($run['trainer_user_id']) || !empty($run['trainer_option_id'])) {
            return true;
        }
        $result = $link ? json_decode((string) ($link['result_json'] ?? ''), true) : null;
        return !empty(array_filter((array) ($result['trainer_user_ids'] ?? array())));
    }

    /** At least one digital attendance mark or signature for the class. */
    public function hasAttendance($runId)
    {
        $h = $this->_h(); $r = $h->_read();
        if ($r->fetchOne('SELECT 1 FROM ' . $h->_table('mmd_course_run_attendance') . ' WHERE run_id = ? LIMIT 1', array((int) $runId))) {
            return true;
        }
        try {
            return (bool) $r->fetchOne('SELECT 1 FROM ' . $h->_table('mmd_attendance_signature') . ' WHERE run_id = ? LIMIT 1', array((int) $runId));
        } catch (Exception $e) {
            return false;
        }
    }

    /** The run folder's Attendance subfolder, created when missing. */
    public function ensureAttendanceFolder($runId)
    {
        return $this->_findOrCreateFolder($this->ensureClassFolder($runId), self::ATTENDANCE);
    }

    /**
     * "2026-12-03-Alfred Ang": the run's first day, then its trainer ("Trainer TBC" when
     * none is assigned). Another run of the same course on the same day with the same
     * trainer gets its class id appended, so two runs never share a folder.
     */
    public function classFolderName(array $run)
    {
        $date    = !empty($run['course_start_date']) ? substr((string) $run['course_start_date'], 0, 10) : 'undated';
        $trainer = Mage::helper('mmd_rolemanager/trainer')->resolveRunTrainer($run);
        $tname   = trim(preg_replace('/[\\\\\/:*?"<>|\s]+/u', ' ', (string) ($trainer['name'] ?? '')));
        $name    = $date . '-' . ($tname !== '' ? $tname : 'Trainer TBC');
        $r = $this->_h()->_read();
        $twin = (int) $r->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->_h()->_table('course_runs') . ' cr
              WHERE cr.product_id = ? AND cr.run_id < ? AND cr.course_start_date = ?
                AND COALESCE(cr.trainer_user_id, 0) = ? AND COALESCE(cr.trainer_option_id, 0) = ?',
            array((int) $run['product_id'], (int) $run['run_id'], (string) $run['course_start_date'],
                (int) $run['trainer_user_id'], (int) $run['trainer_option_id']));
        return $twin > 0 ? $name . ' ' . trim((string) $run['class_id']) : $name;
    }

    public function folderUrl($folderId)
    {
        return 'https://drive.google.com/drive/folders/' . $folderId;
    }

    // ---- Attendance sheets -----------------------------------------------------

    /**
     * Uploads the class's signed attendance PDF and Excel workbook (and on Malaysia the
     * HRD Corp T3/01 attendance list), replacing the previous copies in place (same Drive
     * files). Skipped when nothing in the attendance, signatures or HRD Corp details
     * changed since the last upload, unless $force.
     * Returns true when the files were uploaded.
     */
    public function syncAttendance($runId, $force = false)
    {
        $run = $this->_runRow($runId);
        if (!$run) {
            return false;
        }
        $row = $this->_row($run['run_id']);
        if ((!$row || $row['folder_id'] === '') && (!$this->isConfirmed($run) || !$this->hasAttendance($run['run_id']))) {
            return false;   // no folder before a confirmed class's first digital attendance
        }
        $fingerprint = $this->attendanceFingerprint($run['run_id']);
        $hrdf = Mage::helper('mmd_attendance')->isMalaysiaSite();
        if (!$force && $row && $row['att_fingerprint'] === $fingerprint && $row['pdf_file_id'] && $row['xlsx_file_id']
            && (!$hrdf || !empty($row['hrdf_file_id']))) {
            return false;
        }
        $folder = $this->ensureAttendanceFolder($run['run_id']);
        $row    = $this->_row($run['run_id']);
        $att    = Mage::helper('mmd_attendance');

        list($pdfName, $pdf)   = $att->signedAttendancePdf((int) $run['run_id']);
        list($xlsxName, $xlsx) = $att->attendanceWorkbook((int) $run['run_id'], null);
        $pdfId  = $this->_putFile($folder, $row ? $row['pdf_file_id'] : '', $pdfName, 'application/pdf', $pdf);
        $xlsxId = $this->_putFile($folder, $row ? $row['xlsx_file_id'] : '', $xlsxName, self::XLSX_MIME, $xlsx);
        $data   = array('pdf_file_id' => $pdfId, 'xlsx_file_id' => $xlsxId);
        if ($hrdf) {
            list($hrdfName, $hrdfPdf) = $att->psmbAttendancePdf((int) $run['run_id']);
            $data['hrdf_file_id'] = $this->_putFile($folder, $row && !empty($row['hrdf_file_id']) ? $row['hrdf_file_id'] : '',
                $hrdfName, 'application/pdf', $hrdfPdf);
        }

        $this->_save($run['run_id'], $data + array(
            'att_fingerprint' => $fingerprint, 'synced_at' => $this->_h()->utcNow(), 'error' => null,
        ));
        return true;
    }

    /** Changes whenever a mark, a minute count, a learner, a signature or (Malaysia) a learner's HRD Corp details change. */
    public function attendanceFingerprint($runId)
    {
        $r = $this->_h()->_read();
        $runId = (int) $runId;
        $att = $r->fetchAll(
            'SELECT learner_email, session_key, is_present, minutes_attended, updated_at FROM '
            . $this->_h()->_table('mmd_course_run_attendance') . ' WHERE run_id = ? ORDER BY attendance_id', array($runId));
        $enrol = $r->fetchCol(
            'SELECT LOWER(TRIM(learner_email)) FROM ' . $this->_h()->_table('course_run_enrolments')
            . ' WHERE run_id = ? ORDER BY 1', array($runId));
        if (Mage::helper('mmd_attendance')->isMalaysiaSite()) {
            try {
                $enrol = $r->fetchAll('SELECT LOWER(TRIM(learner_email)) e, learner_name, learner_employer, learner_nric, learner_citizenship, learner_sex FROM '
                    . $this->_h()->_table('course_run_enrolments') . ' WHERE run_id = ? ORDER BY 1', array($runId));
            } catch (Exception $e) {
                // HRD columns not migrated yet: emails only.
            }
        }
        $sig = array();
        try {
            $sig = $r->fetchAll(
                'SELECT signer_role, signer_email, session_key, signed_at FROM '
                . $this->_h()->_table('mmd_attendance_signature') . ' WHERE run_id = ? ORDER BY signed_at, signer_email',
                array($runId));
        } catch (Exception $e) {
        }
        return md5(json_encode(array($att, $enrol, $sig)));
    }

    // ---- Photos ----------------------------------------------------------------

    /**
     * Stores a trainer's class photo in the class folder. $raw is the image as sent
     * (JPEG, PNG or HEIC-converted JPEG); it is re-encoded to a JPEG (upright, at most
     * PHOTO_SIDE px, no location or other metadata) before upload.
     */
    public function uploadPhoto($runId, $raw, $email)
    {
        $run = $this->_runRow($runId);
        if (!$run) {
            throw new Exception('Class not found.');
        }
        $jpeg   = $this->_reencode($raw);
        $folder = $this->ensureClassFolder($run['run_id']);
        $stamp  = Mage::getModel('core/date')->date('Y-m-d H.i.s');
        $name   = trim($run['class_id']) . ' Photo ' . $stamp . '.jpg';
        $id     = $this->_putFile($folder, '', $name, 'image/jpeg', $jpeg);
        $this->_h()->_write()->insert($this->_h()->_table('mmd_class_drive_photo'), array(
            'run_id' => (int) $run['run_id'], 'file_id' => $id, 'file_name' => $name,
            'uploaded_by' => strtolower(trim((string) $email)), 'created_at' => $this->_h()->utcNow(),
        ));
        return $name;
    }

    /** The class's uploaded photos, newest first: [{name, uploaded_at (ISO 8601 UTC), mine}]. */
    public function photos($runId, $email = '')
    {
        $out = array();
        try {
            $rows = $this->_h()->_read()->fetchAll(
                'SELECT file_name, uploaded_by, created_at FROM ' . $this->_h()->_table('mmd_class_drive_photo')
                . ' WHERE run_id = ? ORDER BY photo_id DESC LIMIT 200', array((int) $runId));
        } catch (Exception $e) {
            return $out;   // table not migrated yet
        }
        $email = strtolower(trim((string) $email));
        foreach ($rows as $p) {
            $out[] = array(
                'name'        => (string) $p['file_name'],
                'uploaded_at' => gmdate('c', strtotime($p['created_at'] . ' UTC')),
                'mine'        => $email !== '' && $p['uploaded_by'] === $email,
            );
        }
        return $out;
    }

    protected function _reencode($raw)
    {
        if (!is_string($raw) || $raw === '' || strlen($raw) > self::MAX_PHOTO) {
            throw new Exception('That photo is too large. Please take it again.');
        }
        $info = @getimagesizefromstring($raw);
        if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP), true)
            || $info[0] * $info[1] > 60000000) {
            throw new Exception('Please send a JPEG or PNG photo.');
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            throw new Exception('Please send a JPEG or PNG photo.');
        }
        // Phones may store the camera's rotation in EXIF instead of turning the pixels.
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($raw));
            $turn = array(3 => 180, 6 => -90, 8 => 90);
            if (!empty($exif['Orientation']) && isset($turn[(int) $exif['Orientation']])) {
                $rot = imagerotate($src, $turn[(int) $exif['Orientation']], 0);
                if ($rot) { imagedestroy($src); $src = $rot; }
            }
        }
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, self::PHOTO_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, 88);
        $jpeg = ob_get_clean();
        imagedestroy($src); imagedestroy($dst);
        return $jpeg;
    }

    // ---- Folders ---------------------------------------------------------------

    /** SG: the Non-WSQ Projects folder. MY / GH: "Tertiary Courses" in My Drive, created once. */
    public function rootFolder()
    {
        $saved = trim((string) Mage::getStoreConfig(self::CFG . 'root_folder_id'));
        if ($saved !== '') {
            return $saved;
        }
        if ($this->_h()->countryCode() === 'SG') {
            return self::SG_ROOT;
        }
        $id = $this->_findOrCreateFolder('root', sprintf(self::PARTNER_ROOT, $this->_h()->countryCode()));
        Mage::getModel('core/config')->saveConfig(self::CFG . 'root_folder_id', $id);
        Mage::app()->getStore()->setConfig(self::CFG . 'root_folder_id', $id);
        return $id;
    }

    /** The course's folder under the root: "<SKU>-..." (SG names them "C590-Copilot Studio ..."), else created. */
    protected function _courseFolder(array $run)
    {
        $root = $this->rootFolder();
        $sku  = trim((string) $run['course_sku']);
        if ($this->_courseFolders === null) {
            $this->_courseFolders = array();
            foreach ($this->_children($root, true) as $f) {
                $this->_courseFolders[$f['name']] = $f['id'];
            }
        }
        $want = strtolower($sku);
        foreach ($this->_courseFolders as $name => $id) {
            $n = strtolower(trim($name));
            if ($n === $want || preg_match('/^' . preg_quote($want, '/') . '\s*[-–:]/u', $n)) {
                return $id;
            }
        }
        $title = $this->_courseTitle($run);
        $name  = $sku . ($title !== '' ? '-' . $title : '');
        $id    = $this->_createFolder($root, $name);
        $this->_courseFolders[$name] = $id;
        return $id;
    }

    protected function _courseTitle(array $run)
    {
        $title = (string) Mage::getResourceModel('catalog/product')->getAttributeRawValue(
            (int) $run['product_id'], 'name', Mage::app()->getDefaultStoreView()->getId());
        return trim(preg_replace('/[\\\\\/:*?"<>|]+/', ' ', $title));
    }

    protected function _findOrCreateFolder($parent, $name)
    {
        foreach ($this->_children($parent, true, $name) as $f) {
            return $f['id'];
        }
        return $this->_createFolder($parent, $name);
    }

    protected function _createFolder($parent, $name)
    {
        $res = $this->_call('POST', self::API . '/files?supportsAllDrives=true&fields=id',
            json_encode(array('name' => $name, 'mimeType' => self::FOLDER_MIME, 'parents' => array($parent))),
            array('Content-Type: application/json; charset=UTF-8'));
        return (string) $res['id'];
    }

    /** Child folders (or files) of $parent, optionally with exactly $name. */
    protected function _children($parent, $foldersOnly, $name = null)
    {
        $q = "'" . addslashes($parent) . "' in parents and trashed = false";
        if ($foldersOnly) {
            $q .= " and mimeType = '" . self::FOLDER_MIME . "'";
        }
        if ($name !== null) {
            $q .= " and name = '" . str_replace(array('\\', "'"), array('\\\\', "\\'"), $name) . "'";
        }
        $out = array();
        $page = '';
        do {
            $res = $this->_call('GET', self::API . '/files?' . http_build_query(array(
                'q' => $q, 'fields' => 'nextPageToken,files(id,name)', 'pageSize' => 1000,
                'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true', 'pageToken' => $page,
            )));
            foreach ((array) ($res['files'] ?? array()) as $f) {
                $out[] = $f;
            }
            $page = (string) ($res['nextPageToken'] ?? '');
        } while ($page !== '');
        return $out;
    }

    protected function _exists($fileId)
    {
        return $this->_meta($fileId) !== null;
    }

    /** The file's id, name and parents, or null when it is gone or in the trash. */
    protected function _meta($fileId)
    {
        try {
            $res = $this->_call('GET', self::API . '/files/' . rawurlencode($fileId) . '?supportsAllDrives=true&fields=id,name,trashed,parents');
            return empty($res['trashed']) ? $res : null;
        } catch (Exception $e) {
            if ($e->getCode() === 404) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * Renames $fileId to $name (when given) and moves it into $parent when it sits elsewhere.
     * A folder left empty by the move that is the old layout's "Classes" folder goes to the trash.
     */
    protected function _moveRename($fileId, array $meta, $parent, $name = null)
    {
        $old = array_values(array_diff((array) ($meta['parents'] ?? array()), array($parent)));
        $q = array('supportsAllDrives' => 'true', 'fields' => 'id');
        if ($old) {
            $q['addParents'] = $parent;
            $q['removeParents'] = implode(',', $old);
        }
        $body = $name !== null && $name !== ($meta['name'] ?? null) ? array('name' => $name) : array();
        if (!$old && !$body) {
            return;
        }
        $this->_call('PATCH', self::API . '/files/' . rawurlencode($fileId) . '?' . http_build_query($q),
            json_encode((object) $body), array('Content-Type: application/json; charset=UTF-8'));
        foreach ($old as $p) {
            $pm = $this->_meta($p);
            if ($pm && $pm['name'] === self::OLD_CLASSES && !$this->_children($p, false)) {
                $this->_call('PATCH', self::API . '/files/' . rawurlencode($p) . '?supportsAllDrives=true&fields=id',
                    json_encode(array('trashed' => true)), array('Content-Type: application/json; charset=UTF-8'));
            }
        }
    }

    /**
     * Replaces $fileId's content when it still exists (moving it into $folder when it sits
     * elsewhere), else uploads a new file into $folder. Returns the file id.
     */
    protected function _putFile($folder, $fileId, $name, $mime, $bytes)
    {
        $meta = $fileId !== '' && $fileId !== null ? $this->_meta($fileId) : null;
        if ($meta) {
            $this->_moveRename($fileId, $meta, $folder);
            $this->_call('PATCH', self::UPLOAD . '/files/' . rawurlencode($fileId) . '?uploadType=media&supportsAllDrives=true&fields=id',
                $bytes, array('Content-Type: ' . $mime));
            return $fileId;
        }
        $boundary = 'tclms' . bin2hex(random_bytes(8));
        $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n"
            . json_encode(array('name' => $name, 'parents' => array($folder)))
            . "\r\n--$boundary\r\nContent-Type: $mime\r\n\r\n" . $bytes . "\r\n--$boundary--";
        $res = $this->_call('POST', self::UPLOAD . '/files?uploadType=multipart&supportsAllDrives=true&fields=id',
            $body, array('Content-Type: multipart/related; boundary=' . $boundary));
        return (string) $res['id'];
    }

    // ---- Other uploads -----------------------------------------------------------

    /**
     * Uploads a file into the folder $folderName at the top of the site account's My Drive (created when
     * missing) with $description as its Drive description. SG: the PSEA Withdrawal Forms go to
     * sales@tertiarycourses.com.sg's "PSEA" folder (MMD_Psea, user request 2026-12-20).
     *
     * @return array{id: string, url: string}
     */
    public function uploadToMyDriveFolder($folderName, $name, $mime, $bytes, $description = '')
    {
        $folder = $this->_findOrCreateFolder('root', $folderName);
        $boundary = 'tcmms' . bin2hex(random_bytes(8));
        $meta = array('name' => $name, 'parents' => array($folder));
        if ($description !== '') {
            $meta['description'] = $description;
        }
        $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n" . json_encode($meta)
            . "\r\n--$boundary\r\nContent-Type: $mime\r\n\r\n" . $bytes . "\r\n--$boundary--";
        $res = $this->_call('POST', self::UPLOAD . '/files?uploadType=multipart&supportsAllDrives=true&fields=id,webViewLink',
            $body, array('Content-Type: multipart/related; boundary=' . $boundary));
        return array('id' => (string) $res['id'], 'url' => (string) ($res['webViewLink'] ?? ''));
    }

    // ---- HTTP ------------------------------------------------------------------

    protected function _call($method, $url, $body = null, array $headers = array())
    {
        if (!$this->isActive()) {
            throw new Exception('Class Drive is not available on this site.');
        }
        $ch = curl_init($url);
        $opts = array(
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => array_merge(array('Authorization: Bearer ' . $this->_accessToken()), $headers),
        );
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new Exception('Google Drive did not answer: ' . $err);
        }
        $json = json_decode((string) $raw, true);
        if ($code >= 400) {
            $msg = is_array($json) && isset($json['error']['message']) ? $json['error']['message'] : substr((string) $raw, 0, 300);
            throw new Exception('Google Drive ' . $code . ': ' . $msg, $code);
        }
        return is_array($json) ? $json : array();
    }

    protected function _accessToken()
    {
        if ($this->_token) {
            return $this->_token;
        }
        if ($key = $this->_saKey()) {
            return $this->_token = $this->_serviceAccountToken($key);
        }
        $gmail = Mage::helper('mmd_email/gmail');
        if ($gmail->hasServiceAccount()) {
            return $this->_token = $gmail->getServiceAccountToken(self::SCOPE);
        }
        $c  = $gmail->getConfig();
        $id = trim((string) Mage::getStoreConfig(self::CFG . 'client_id')) ?: $c['client_id'];
        $se = trim((string) Mage::getStoreConfig(self::CFG . 'client_secret')) ?: $c['client_secret'];
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_POSTFIELDS => http_build_query(array(
                'client_id' => $id, 'client_secret' => $se,
                'refresh_token' => $this->_refreshToken(), 'grant_type' => 'refresh_token',
            )),
        ));
        $res = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        if (empty($res['access_token'])) {
            throw new Exception('Google Drive sign-in failed: ' . ($res['error_description'] ?? $res['error'] ?? 'no token'));
        }
        return $this->_token = $res['access_token'];
    }

    /**
     * Class Drive's own service-account key (mmd_mobileapi/class_drive/sa_key), used on MY and GH
     * so Drive works without switching their Gmail sending to a service account. It acts as
     * class_drive/user, else the site's Google account (mmd_email/google/user).
     *
     * @return array|null
     */
    protected function _saKey()
    {
        $key = json_decode(trim((string) Mage::getStoreConfig(self::CFG . 'sa_key')), true);
        return is_array($key) && ($key['type'] ?? '') === 'service_account'
            && !empty($key['client_email']) && !empty($key['private_key']) ? $key : null;
    }

    protected function _serviceAccountToken(array $key)
    {
        $user = trim((string) Mage::getStoreConfig(self::CFG . 'user'))
            ?: trim((string) Mage::getStoreConfig('mmd_email/google/user'));
        $b64 = function ($d) { return rtrim(strtr(base64_encode($d), '+/', '-_'), '='); };
        $now = time();
        $jwt = $b64(json_encode(array('alg' => 'RS256', 'typ' => 'JWT'))) . '.' . $b64(json_encode(array(
            'iss' => $key['client_email'], 'sub' => $user, 'scope' => self::SCOPE,
            'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
        )));
        if (!openssl_sign($jwt, $sig, $key['private_key'], 'sha256WithRSAEncryption')) {
            throw new Exception('Google Drive sign-in failed: the service-account key could not sign.');
        }
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, array(
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_POSTFIELDS => http_build_query(array(
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . $b64($sig),
            )),
        ));
        $res = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        if (empty($res['access_token'])) {
            throw new Exception('Google Drive sign-in failed: ' . ($res['error_description'] ?? $res['error'] ?? 'no token'));
        }
        return $res['access_token'];
    }

    protected function _refreshToken()
    {
        return trim((string) Mage::getStoreConfig(self::CFG . 'refresh_token'));
    }

    // ---- Storage ---------------------------------------------------------------

    protected function _runRow($runId)
    {
        return $this->_h()->_read()->fetchRow(
            'SELECT run_id, class_id, product_id, course_sku, course_start_date, course_end_date, trainer_user_id, trainer_option_id FROM '
            . $this->_h()->_table('course_runs') . ' WHERE run_id = ?', array((int) $runId)) ?: null;
    }

    protected function _row($runId)
    {
        $row = $this->_h()->_read()->fetchRow(
            'SELECT * FROM ' . $this->_h()->_table('mmd_class_drive') . ' WHERE run_id = ?', array((int) $runId));
        if (!$row) {
            return null;
        }
        foreach (array('folder_id', 'pdf_file_id', 'xlsx_file_id', 'att_fingerprint') as $k) {
            $row[$k] = (string) $row[$k];
        }
        return $row;
    }

    public function saveError($runId, $message)
    {
        $this->_save($runId, array('error' => mb_substr((string) $message, 0, 500)));
    }

    protected function _save($runId, array $data)
    {
        $data['run_id']     = (int) $runId;
        $data['updated_at'] = $this->_h()->utcNow();
        $this->_h()->_write()->insertOnDuplicate($this->_h()->_table('mmd_class_drive'), $data,
            array_values(array_diff(array_keys($data), array('run_id'))));
    }
}

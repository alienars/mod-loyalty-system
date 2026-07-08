<?php

namespace LoyaltySystem\Support;

use WHMCS\Database\Capsule;

/**
 * Translation service for the Loyalty System module.
 *
 *   new Lang('admin')                  → reads mod_loyalty_settings.admin_language;
 *                                        'english' (default), 'farsi', or 'auto'
 *                                        ('auto' falls back to WHMCS admin language)
 *   new Lang('client')                 → client session language ($_SESSION['Language'])
 *   new Lang('client', $vars['language']) → explicit language wins (used by hooks
 *                                        which receive a resolved language from WHMCS)
 *   new Lang('auto')                   → infer from session
 *
 *   $lang->trans('key')
 *   $lang->trans('downgrade_message', ['tier' => 'Gold', 'days' => 14])
 *   $lang->isRtl()
 *
 * Files are loaded lazily from /lang/{english,farsi}.php and cached
 * in-process. Missing keys fall back to English, then to the raw key.
 *
 * "persian" is normalised to "farsi" — they map to the same file
 * (lang/persian.php is a thin alias that includes lang/farsi.php).
 */
class Lang
{
    /** @var array<string,array<string,string>> */
    private static $cache = [];

    /** @var string|null Cached admin-language setting; null until first read. */
    private static $adminLangCache;

    /** @var string|null Phase 9.11 — cached WHMCS global default Language. */
    private static $whmcsDefaultLangCache;

    /** @var string */
    private $context;

    /** @var string|null Explicit language override (takes precedence over context detection). */
    private $explicitLanguage;

    public function __construct($context = 'auto', $explicitLanguage = null)
    {
        $this->context = $context;
        $this->explicitLanguage = $explicitLanguage;
    }

    public function trans($key, array $replacements = [])
    {
        $lang = $this->detectLanguage();
        $strings = $this->load($lang);

        $value = isset($strings[$key]) ? $strings[$key] : null;
        if ($value === null && $lang !== 'english') {
            $english = $this->load('english');
            $value = isset($english[$key]) ? $english[$key] : null;
        }
        if ($value === null) {
            $value = $key;
        }

        foreach ($replacements as $k => $v) {
            $value = str_replace('{' . $k . '}', (string) $v, $value);
        }
        return $value;
    }

    /**
     * Translate + htmlspecialchars in one call.
     */
    public function e($key, array $replacements = [])
    {
        return htmlspecialchars((string) $this->trans($key, $replacements), ENT_QUOTES, 'UTF-8');
    }

    public function isRtl()
    {
        $lang = $this->detectLanguage();
        return in_array($lang, ['farsi', 'persian', 'arabic', 'hebrew', 'urdu'], true);
    }

    public function currentLanguage()
    {
        return $this->detectLanguage();
    }

    public function setContext($context)
    {
        $this->context = $context;
        return $this;
    }

    public function setExplicitLanguage($language)
    {
        $this->explicitLanguage = $language;
        return $this;
    }

    // ────────────────────────────────────────────────────────────────────

    private function detectLanguage()
    {
        // 1. Explicit override always wins (used by hooks that receive
        //    a pre-resolved language from WHMCS via $vars['language']).
        if ($this->explicitLanguage !== null && $this->explicitLanguage !== '') {
            return $this->normalize($this->explicitLanguage);
        }

        // 2. Direct language pin (e.g. for tests / forced rendering).
        if ($this->context === 'english' || $this->context === 'farsi') {
            return $this->context;
        }

        // 3. Admin context → admin-language setting first, WHMCS fallback.
        if ($this->context === 'admin') {
            return $this->detectAdminLanguage();
        }

        // 4. Client context → client's session language.
        if ($this->context === 'client') {
            return $this->normalize($this->readClientSessionLang());
        }

        // 5. Auto: infer from whichever side of WHMCS the session belongs to.
        if (!empty($_SESSION['uid'])) {
            return $this->normalize($this->readClientSessionLang());
        }
        if (!empty($_SESSION['adminid'])) {
            return $this->detectAdminLanguage();
        }
        return $this->normalize($this->readClientSessionLang());
    }

    /**
     * Phase 9.11 — Client-side language fallback chain. Fixes the bug
     * where a freshly-logged-in client saw an English/LTR loyalty
     * dashboard for one request before the WHMCS theme set its session
     * Language. Strict order:
     *   1. $_SESSION['Language'] / 'language' / 'userlang' (active override)
     *   2. (caller-supplied client.language is passed in via $explicitLanguage)
     *   3. WHMCS GLOBAL DEFAULT — $GLOBALS['CONFIG']['Language']
     *      → tblconfiguration WHERE setting='Language'
     *   4. 'english' (hard last-resort)
     */
    private function readClientSessionLang()
    {
        if (!empty($_SESSION['Language'])) return $_SESSION['Language'];
        if (!empty($_SESSION['language'])) return $_SESSION['language'];
        if (!empty($_SESSION['userlang'])) return $_SESSION['userlang'];

        $whmcsDefault = self::whmcsDefaultLanguage();
        if ($whmcsDefault !== '') {
            return $whmcsDefault;
        }
        return 'english';
    }

    /**
     * Phase 9.11 — Read the WHMCS system-wide default language.
     * In-memory cached per request. Tries the globals first (fast,
     * already-resolved by WHMCS bootstrap), falls back to a direct
     * read of tblconfiguration so we work even in contexts where the
     * global hasn't been hydrated yet (early hooks).
     */
    public static function whmcsDefaultLanguage()
    {
        if (self::$whmcsDefaultLangCache !== null) {
            return self::$whmcsDefaultLangCache;
        }
        if (!empty($GLOBALS['CONFIG']['Language'])) {
            return self::$whmcsDefaultLangCache = (string) $GLOBALS['CONFIG']['Language'];
        }
        try {
            $row = Capsule::table('tblconfiguration')
                ->where('setting', 'Language')
                ->first(['value']);
            if ($row && !empty($row->value)) {
                return self::$whmcsDefaultLangCache = (string) $row->value;
            }
        } catch (\Throwable $e) {
            // fall through to empty
        }
        return self::$whmcsDefaultLangCache = '';
    }

    /**
     * Admin-context detection: respect the module setting, fall back
     * to WHMCS admin language only when setting is 'auto'.
     */
    private function detectAdminLanguage()
    {
        $setting = $this->readAdminLanguageSetting();

        if ($setting === 'english' || $setting === 'farsi') {
            return $setting;
        }

        // 'auto' (or unrecognised) → follow WHMCS admin language
        if (!empty($_SESSION['adminlang'])) {
            return $this->normalize($_SESSION['adminlang']);
        }
        if (!empty($GLOBALS['CONFIG']['Language'])) {
            return $this->normalize($GLOBALS['CONFIG']['Language']);
        }
        return 'english';
    }

    private function readAdminLanguageSetting()
    {
        if (self::$adminLangCache !== null) {
            return self::$adminLangCache;
        }
        try {
            $row = Capsule::table('mod_loyalty_settings')
                ->where('setting_key', 'admin_language')
                ->first(['setting_value']);
            $val = $row ? strtolower(trim((string) $row->setting_value)) : 'english';
            if (!in_array($val, ['english', 'farsi', 'auto'], true)) {
                $val = 'english';
            }
            return self::$adminLangCache = $val;
        } catch (\Throwable $e) {
            return self::$adminLangCache = 'english';
        }
    }

    private function normalize($lang)
    {
        $lang = strtolower(trim((string) $lang));
        if ($lang === '') {
            return 'english';
        }
        if ($lang === 'persian') {
            return 'farsi';
        }
        return $lang;
    }

    private function load($lang)
    {
        if (isset(self::$cache[$lang])) {
            return self::$cache[$lang];
        }

        // module root = src/Support/Lang.php → two levels up
        $moduleRoot = dirname(__DIR__, 2);
        $file = $moduleRoot . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . $lang . '.php';
        if (!is_file($file)) {
            $file = $moduleRoot . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'english.php';
        }

        $_ADDONLANG = [];
        if (is_file($file)) {
            include $file;
        }
        return self::$cache[$lang] = is_array($_ADDONLANG) ? $_ADDONLANG : [];
    }

    public static function clearCache()
    {
        self::$cache = [];
        self::$adminLangCache = null;
        self::$whmcsDefaultLangCache = null;
    }
}

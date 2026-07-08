<?php

namespace LoyaltySystem\Http\Admin\Controllers;

use LoyaltySystem\Config\ConfigKeys;
use LoyaltySystem\Config\ConfigRepository;
use LoyaltySystem\Rbac\RequiresPermission;
use LoyaltySystem\Rbac\Scopes;
use LoyaltySystem\Repositories\TierRepository;
use LoyaltySystem\Services\CurrencyService;
use LoyaltySystem\Services\RoundingService;
use LoyaltySystem\Services\TierService;
use LoyaltySystem\Support\Validator;

class TiersController extends BaseController
{
    use RequiresPermission;

    protected $requiredScope = Scopes::MANAGE_TIERS;

    /** @var TierService */
    private $tiers;
    /** @var TierRepository */
    private $tierRepo;
    /** @var RoundingService */
    private $rounding;
    /** @var CurrencyService */
    private $currency;

    public function __construct(
        ConfigRepository $config,
        TierService $tiers,
        TierRepository $tierRepo,
        RoundingService $rounding,
        CurrencyService $currency
    ) {
        parent::__construct($config);
        $this->tiers = $tiers;
        $this->tierRepo = $tierRepo;
        $this->rounding = $rounding;
        $this->currency = $currency;
    }

    public function index()
    {
        $tiers = $this->tierRepo->all();

        // Decorate each tier with the live converted/rounded base-currency threshold.
        $hasUsd = $this->currency->isUsdConfigured();
        $usdRate = $hasUsd ? $this->safeUsdRate() : null;

        // Hysteresis state map (tier id => published thresholds) — the values
        // actually in force. Read once; fall back to live smart-round only
        // before the first evaluation has anchored a tier.
        $state = $this->config->getJson(ConfigKeys::TIER_THRESHOLD_STATE, []);
        if (!is_array($state)) {
            $state = [];
        }

        $decorated = [];
        foreach ($tiers as $t) {
            $clientCount = $this->tierRepo->clientCount($t->id);
            $entry = (isset($state[(string) $t->id]) && is_array($state[(string) $t->id]))
                ? $state[(string) $t->id]
                : null;

            $minBase = ($entry !== null && isset($entry['min']) && $entry['min'] !== null)
                ? (float) $entry['min']
                : ($usdRate !== null ? $this->rounding->smartRound($t->min_purchase_usd * $usdRate) : null);
            $maxBase = ($entry !== null && isset($entry['max']) && $entry['max'] !== null)
                ? (float) $entry['max']
                : (($usdRate !== null && $t->max_purchase_usd !== null)
                    ? $this->rounding->smartRound($t->max_purchase_usd * $usdRate)
                    : null);
            $decorated[] = (object) [
                'row' => $t,
                'client_count' => $clientCount,
                'min_base' => $minBase,
                'max_base' => $maxBase,
            ];
        }

        $this->render('tiers/index', [
            'tiers' => $decorated,
            'baseSymbol' => $this->currency->getBaseSymbol(),
            'hasUsd' => $hasUsd,
            'usdRate' => $usdRate,
            'qualificationWindowDays' => $this->config->getFloat(ConfigKeys::TIER_QUALIFICATION_WINDOW_DAYS, 365),
            // Feed health for the rate-source banner (last good value + last attempt).
            'feedStatus' => $this->currency->getFeedStatus(),
        ]);
    }

    public function doCreate()
    {
        $this->renderForm(null);
    }

    public function doEdit()
    {
        $tier = $this->tierRepo->find($this->input('id'));
        if (!$tier) {
            $this->setFlash('error', $this->t('tiers_not_found'));
            $this->redirect('tiers');
        }
        $this->renderForm($tier);
    }

    public function doStore()
    {
        $this->verifyCsrf();

        $payload = $this->collectFormData();
        $errors = $this->validatePayload($payload);

        if (!empty($errors)) {
            $this->setFlash('error', reset($errors));
            $this->renderForm(null, $payload, $errors);
            return;
        }

        try {
            $tierId = $this->tiers->create($payload);
            $this->handleIconUpload($tierId);
            $this->setFlash('success', $this->t('tiers_created', ['name' => $payload['name']]));
            $this->redirect('tiers');
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('tiers_create_failed', ['error' => $e->getMessage()]));
            $this->renderForm(null, $payload);
        }
    }

    public function doUpdate()
    {
        $this->verifyCsrf();
        $id = (int) $this->input('id');
        $tier = $this->tierRepo->find($id);
        if (!$tier) {
            $this->setFlash('error', $this->t('tiers_not_found'));
            $this->redirect('tiers');
        }

        $payload = $this->collectFormData();
        $errors = $this->validatePayload($payload, $id);

        if (!empty($errors)) {
            $this->setFlash('error', reset($errors));
            $this->renderForm($tier, $payload, $errors);
            return;
        }

        try {
            $this->tiers->update($id, $payload);
            $this->handleIconUpload($id);
            $this->setFlash('success', $this->t('tiers_updated', ['name' => $payload['name']]));
            $this->redirect('tiers');
        } catch (\Throwable $e) {
            $this->setFlash('error', $this->t('tiers_update_failed', ['error' => $e->getMessage()]));
            $this->renderForm($tier, $payload);
        }
    }

    public function doDelete()
    {
        $this->verifyCsrf();
        try {
            $this->tiers->delete($this->input('id'));
            $this->setFlash('success', $this->t('tiers_deleted'));
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('tiers');
    }

    public function doToggle()
    {
        $this->verifyCsrf();
        try {
            $this->tiers->toggleActive($this->input('id'));
            $this->setFlash('success', $this->t('flash_status_changed'));
        } catch (\Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('tiers');
    }

    public function doMoveUp()
    {
        $this->verifyCsrf();
        $this->tiers->move($this->input('id'), 'up');
        $this->redirect('tiers');
    }

    public function doMoveDown()
    {
        $this->verifyCsrf();
        $this->tiers->move($this->input('id'), 'down');
        $this->redirect('tiers');
    }

    // ────────────────────────────────────────────────────────────────

    private function renderForm($tier, array $formData = null, array $errors = [])
    {
        $values = $formData !== null ? $formData : $this->tierToFormData($tier);

        $hasUsd = $this->currency->isUsdConfigured();
        $usdRate = $hasUsd ? $this->safeUsdRate() : null;

        // Live preview based on the current values.
        $minUsd = (float) ($values['min_purchase_usd'] ?? 0);
        $maxUsd = ($values['max_purchase_usd'] ?? '') !== '' ? (float) $values['max_purchase_usd'] : null;

        $preview = [
            'min_raw'      => $usdRate !== null ? $minUsd * $usdRate : null,
            'min_rounded'  => $usdRate !== null ? $this->rounding->smartRound($minUsd * $usdRate) : null,
            'max_raw'      => ($usdRate !== null && $maxUsd !== null) ? $maxUsd * $usdRate : null,
            'max_rounded'  => ($usdRate !== null && $maxUsd !== null) ? $this->rounding->smartRound($maxUsd * $usdRate) : null,
        ];

        $marginPct = max(0.0, min(50.0,
            $this->config->getFloat(ConfigKeys::TIER_THRESHOLD_HYSTERESIS_PERCENT, 2.0)
        ));
        $hysteresis = ($usdRate !== null && $minUsd > 0)
            ? $this->buildHysteresisPreview($minUsd, $usdRate, $marginPct, $tier)
            : null;

        $this->render('tiers/form', [
            'tier'        => $tier,
            'values'      => $values,
            'errors'      => $errors,
            'isEdit'      => $tier !== null,
            'hasUsd'      => $hasUsd,
            'usdRate'     => $usdRate,
            'baseSymbol'  => $this->currency->getBaseSymbol(),
            'preview'     => $preview,
            'hysteresis'  => $hysteresis,
            'marginPct'   => $marginPct,
            // Phase 15 — absolute icon URL (admin pages live under /admin/,
            // so a relative path would resolve to /admin/modules/... and 404).
            'iconUrl'     => ($tier && !empty($tier->icon_path))
                ? $this->moduleAssetUrl($tier->icon_path)
                : null,
        ]);
    }

    /**
     * Compute the Schmitt-trigger dead-band around a tier's min threshold so
     * the admin can see, at a glance, exactly how far the USD rate must move
     * before the rounded threshold jumps a level.
     *
     * Anchored to the LIVE smart-round of (minUsd × rate) — i.e. what saving
     * this tier now would publish — which keeps it consistent with the
     * live "Threshold preview" box and makes the band fully recomputable in
     * JS as the admin types. When an existing tier's persisted effective
     * value lags the live anchor (hysteresis is holding it), that real value
     * is surfaced separately so the admin sees the lag honestly.
     *
     * @return array
     */
    private function buildHysteresisPreview($minUsd, $usdRate, $marginPct, $tier)
    {
        // The "anatomy" of each trigger, in four explicit layers so the admin
        // never has to do mental math:
        //   1. current_base   — where the converted value sits right now
        //   2. boundary_*     — the RAW smartRound snap line (no hysteresis)
        //   3. protected_*    — that line after the ±margin is applied (the
        //                       real trigger point)
        //   4. *_threshold    — the new rounded tier threshold once it fires
        // plus rate_* — the USD rate that lands the converted value on (3).
        $anchorRaw = $minUsd * $usdRate;
        list($snap, $lo, $hi) = $this->rounding->snapBounds($anchorRaw);

        $m = max(0.0, (float) $marginPct) / 100.0;

        // Each adjacent boundary forms a bistable hysteresis loop with TWO
        // gateways, because the hold-region is state-dependent:
        //
        //  Lower boundary ($lo, shared with the tier below):
        //    leave  (here→below): value drops below  $lo·(1−m)   [protectedDown]
        //    return (below→here): value rises  above $lo·(1+m)   [returnUp]
        //    → bistable "stability zone" = [$lo·(1−m), $lo·(1+m)]
        //
        //  Upper boundary ($hi, shared with the tier above):
        //    leave  (here→above): value rises  above $hi·(1+m)   [protectedUp]
        //    return (above→here): value drops below  $hi·(1−m)   [returnDown]
        //    → bistable "stability zone" = [$hi·(1−m), $hi·(1+m)]
        $protectedUp   = $hi * (1.0 + $m);   // leave UP (→ next tier)
        $returnDown    = $hi * (1.0 - $m);   // return from next tier back here
        $protectedDown = $lo * (1.0 - $m);   // leave DOWN (→ previous tier)
        $returnUp      = $lo * (1.0 + $m);   // return from previous tier back here

        $rateUp         = $minUsd > 0 ? $protectedUp   / $minUsd : 0.0;
        $rateReturnDown = $minUsd > 0 ? $returnDown    / $minUsd : 0.0;
        $rateDown       = $minUsd > 0 ? $protectedDown / $minUsd : 0.0;
        $rateReturnUp   = $minUsd > 0 ? $returnUp      / $minUsd : 0.0;

        $effective = null;
        if ($tier) {
            $state = $this->config->getJson(ConfigKeys::TIER_THRESHOLD_STATE, []);
            if (is_array($state)
                && isset($state[(string) $tier->id]['min'])
                && $state[(string) $tier->id]['min'] !== null) {
                $effective = (float) $state[(string) $tier->id]['min'];
            }
        }

        return [
            'margin_pct'     => (float) $marginPct,
            'anchor'         => $snap,         // current stable threshold (live snap)
            'current_base'   => $anchorRaw,    // layer 1 — unrounded "you are here"
            'rate_current'   => $usdRate,
            // ── UPPER transition (current ↔ tier above) ─────────
            'up_threshold'    => $this->rounding->smartRound($protectedUp), // upper neighbour state
            'up_leave'        => $protectedUp,    // leave UP gateway   (rise above → next tier)
            'up_leave_rate'   => $rateUp,
            'up_return'       => $returnDown,     // return gateway     (drop below → back here)
            'up_return_rate'  => $rateReturnDown,
            // ── LOWER transition (current ↔ tier below) ─────────
            'down_threshold'  => $this->rounding->smartRound($protectedDown), // lower neighbour state
            'down_leave'      => $protectedDown,  // leave DOWN gateway (drop below → previous tier)
            'down_leave_rate' => $rateDown,
            'down_return'     => $returnUp,       // return gateway     (rise above → back here)
            'down_return_rate'=> $rateReturnUp,
            // Truthful runtime state: the persisted value currently in force.
            // When it differs from $snap, the band is actively holding (lag).
            'effective'      => $effective,
            'is_holding'     => ($effective !== null && abs($effective - $snap) > 0.001),
        ];
    }

    private function tierToFormData($tier)
    {
        if (!$tier) {
            return [
                'name' => '',
                'slug' => '',
                'sort_order' => '',
                'color' => '',
                'icon' => '',
                'min_purchase_usd' => 0,
                'max_purchase_usd' => '',
                'allow_wallet_shortcut' => 0,
                'is_active' => 1,
            ];
        }
        return [
            'name' => $tier->name,
            'slug' => $tier->slug,
            'sort_order' => $tier->sort_order,
            'color' => $tier->color,
            'icon' => $tier->icon,
            'min_purchase_usd' => $tier->min_purchase_usd,
            'max_purchase_usd' => $tier->max_purchase_usd,
            'allow_wallet_shortcut' => (int) $tier->allow_wallet_shortcut,
            'is_active' => (int) $tier->is_active,
        ];
    }

    private function collectFormData()
    {
        return [
            'name' => trim((string) $this->input('name', '')),
            'slug' => trim((string) $this->input('slug', '')),
            'sort_order' => $this->input('sort_order', ''),
            'color' => trim((string) $this->input('color', '')),
            'icon' => trim((string) $this->input('icon', '')),
            'min_purchase_usd' => $this->input('min_purchase_usd', 0),
            'max_purchase_usd' => $this->input('max_purchase_usd', ''),
            'allow_wallet_shortcut' => $this->input('allow_wallet_shortcut') ? 1 : 0,
            'is_active' => $this->input('is_active') ? 1 : 0,
        ];
    }

    private function validatePayload(array $data, $excludeId = null)
    {
        $v = new Validator($data);
        $v->required('name', 'Name')
          ->maxLength('name', 80, 'Name')
          ->maxLength('slug', 80, 'Slug')
          ->numeric('min_purchase_usd', 'Minimum purchase')->min('min_purchase_usd', 0, 'Minimum purchase');

        if (($data['max_purchase_usd'] ?? '') !== '') {
            $v->numeric('max_purchase_usd', 'Maximum purchase')
              ->min('max_purchase_usd', 0, 'Maximum purchase');
            if (is_numeric($data['min_purchase_usd']) && is_numeric($data['max_purchase_usd'])
                && (float) $data['max_purchase_usd'] <= (float) $data['min_purchase_usd']) {
                return ['max_purchase_usd' => 'Maximum purchase must be greater than minimum.'];
            }
        }

        return $v->errors();
    }

    private function safeUsdRate()
    {
        try {
            return $this->currency->getUsdRate();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function handleIconUpload($tierId)
    {
        if (empty($_FILES['tier_icon']) || $_FILES['tier_icon']['error'] !== UPLOAD_ERR_OK) {
            return;
        }

        $file = $_FILES['tier_icon'];

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($file['tmp_name']);
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
        if (!in_array($mime, $allowed, true)) {
            throw new \RuntimeException('Invalid file type. Only JPEG, PNG, GIF, WebP, or SVG images are allowed.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            throw new \RuntimeException('Icon file too large. Maximum size is 2 MB.');
        }

        $extMap = [
            'image/jpeg'    => 'jpg',
            'image/png'     => 'png',
            'image/gif'     => 'gif',
            'image/webp'    => 'webp',
            'image/svg+xml' => 'svg',
        ];
        $ext = $extMap[$mime];

        $dir = $this->moduleRoot() . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'tier-icons';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // Remove old icon file if one exists for this tier.
        $existing = $this->tierRepo->find((int) $tierId);
        if ($existing && !empty($existing->icon_path)) {
            $oldAbs = $this->moduleRoot() . DIRECTORY_SEPARATOR
                . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $existing->icon_path), DIRECTORY_SEPARATOR);
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        $filename = 'tier-' . (int) $tierId . '-' . substr(md5_file($file['tmp_name']), 0, 8) . '.' . $ext;
        $dest     = $dir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            throw new \RuntimeException('Failed to save the uploaded icon.');
        }

        $this->tierRepo->update((int) $tierId, ['icon_path' => 'assets/tier-icons/' . $filename]);
    }

    private function moduleRoot()
    {
        return realpath(__DIR__ . '/../../../../');
    }
}

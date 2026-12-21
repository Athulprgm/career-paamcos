<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PigmiQrService
{
    public function __construct(
        protected SimpleQrGenerator $qrGenerator
    ) {}

    /**
     * Get Bank QR configuration and optional prefilled UPI QR payload.
     *
     * @return array<string, mixed>
     */
    public function getBankQrConfig(?float $amount = null, ?string $note = null): array
    {
        $qrEnabled = (bool) Setting::get('pigmi.qr_enabled', true);
        $autoVerifyUpi = (bool) Setting::get('pigmi.auto_verify_upi', false);
        $bankName = (string) Setting::get('pigmi.bank_name', 'MultiCred Co-operative Society Bank');
        $payeeName = (string) Setting::get('pigmi.payee_name', 'Pristine Agro Co-operative Society');
        $upiId = trim((string) Setting::get('pigmi.upi_id', ''));
        $qrImagePath = trim((string) Setting::get('pigmi.qr_image_path', ''));
        $qrRawPayload = trim((string) Setting::get('pigmi.qr_raw_payload', ''));
        $qrDecodedData = $qrRawPayload !== '' ? $this->parseUpiUri($qrRawPayload) : null;

        if ($upiId === '' && is_array($qrDecodedData) && ! empty($qrDecodedData['pa'])) {
            $upiId = trim((string) $qrDecodedData['pa']);
        }
        if ($payeeName === '' && is_array($qrDecodedData) && ! empty($qrDecodedData['pn'])) {
            $payeeName = trim((string) $qrDecodedData['pn']);
        }

        $qrImageUrl = null;
        if ($qrImagePath !== '') {
            if (str_starts_with($qrImagePath, 'http://') || str_starts_with($qrImagePath, 'https://')) {
                $qrImageUrl = $qrImagePath;
            } else {
                $relative = ltrim((string) preg_replace('#^/?storage/#', '', $qrImagePath), '/');
                $qrImageUrl = asset('storage/'.$relative);
            }
        }

        $baseUpiUri = $this->buildUpiUriFromPayload($qrRawPayload, null, $note, $upiId, $payeeName);
        $prefilledUpiUri = ($amount !== null && $amount > 0)
            ? $this->buildUpiUriFromPayload($qrRawPayload, $amount, $note, $upiId, $payeeName)
            : null;

        $activeUri = $prefilledUpiUri ?? $baseUpiUri;
        $qrMatrix = null;
        $qrSvgDataUri = null;
        $qrSvg = null;

        if ($activeUri !== null) {
            try {
                $qrMatrix = $this->qrGenerator->matrix($activeUri);
                $qrSvg = $this->qrGenerator->toSvg($activeUri, 240, 2);
                $qrSvgDataUri = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);
            } catch (\Throwable) {
                // Fallback to compact UPI URI (pa, pn, am, cu, tn) if full payload exceeds Version 10 capacity
                if ($upiId !== '') {
                    $compactUri = $this->buildUpiUri($upiId, $payeeName, $amount, $note);
                    try {
                        $qrMatrix = $this->qrGenerator->matrix($compactUri);
                        $qrSvg = $this->qrGenerator->toSvg($compactUri, 240, 2);
                        $qrSvgDataUri = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);
                        $prefilledUpiUri = ($amount !== null && $amount > 0) ? $compactUri : $prefilledUpiUri;
                    } catch (\Throwable) {
                        // Keep null if compact URI still exceeds matrix bounds
                    }
                }
            }
        }

        return [
            'qr_enabled' => $qrEnabled,
            'auto_verify_upi' => $autoVerifyUpi,
            'bank_name' => $bankName,
            'payee_name' => $payeeName,
            'upi_id' => $upiId,
            'qr_image_path' => $qrImagePath !== '' ? $qrImagePath : null,
            'qr_image_url' => $qrImageUrl,
            'qr_raw_payload' => $qrRawPayload !== '' ? $qrRawPayload : null,
            'qr_decoded_data' => $qrDecodedData,
            'upi_uri' => $baseUpiUri,
            'prefilled_upi_uri' => $prefilledUpiUri,
            'prefilled_amount' => ($amount !== null && $amount > 0) ? round($amount, 2) : null,
            'qr_svg' => $qrSvg,
            'qr_svg_data_uri' => $qrSvgDataUri,
            'qr_matrix' => $qrMatrix,
            'is_configured' => ($qrImageUrl !== null || $upiId !== '' || $qrRawPayload !== ''),
        ];
    }

    /**
     * Parse a UPI payment URI into its decoded query parameters.
     *
     * @return array<string, string>|null
     */
    public function parseUpiUri(string $uri): ?array
    {
        $trimmed = trim($uri);
        if ($trimmed === '' || ! str_starts_with(strtolower($trimmed), 'upi://pay')) {
            return null;
        }

        $query = parse_url($trimmed, PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return null;
        }

        $params = [];
        parse_str($query, $params);

        $normalized = [];
        foreach ($params as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $normalized[$key] = (string) $value;
            }
        }

        return $normalized !== [] ? $normalized : null;
    }

    /**
     * Build a UPI URI from a stored default QR payload (preserving merchant/bank params)
     * or fall back to configured UPI ID + payee name.
     */
    public function buildUpiUriFromPayload(
        string $rawPayload,
        ?float $amount = null,
        ?string $note = null,
        ?string $fallbackUpiId = null,
        ?string $fallbackPayeeName = null
    ): ?string {
        $parsed = $this->parseUpiUri($rawPayload);
        if ($parsed !== null && ! empty($parsed['pa'])) {
            if (! isset($parsed['cu']) || trim($parsed['cu']) === '') {
                $parsed['cu'] = 'INR';
            }

            if ($amount !== null && $amount > 0) {
                $parsed['am'] = number_format($amount, 2, '.', '');
            } else {
                unset($parsed['am']);
            }

            if ($note !== null && trim($note) !== '') {
                $parsed['tn'] = substr(trim($note), 0, 80);
            }

            return 'upi://pay?'.http_build_query($parsed, '', '&', PHP_QUERY_RFC3986);
        }

        $upiId = trim((string) $fallbackUpiId);
        if ($upiId !== '') {
            return $this->buildUpiUri($upiId, (string) $fallbackPayeeName, $amount, $note);
        }

        return null;
    }

    /**
     * Build standard NPCI UPI payment URI.
     */
    public function buildUpiUri(string $upiId, string $payeeName, ?float $amount = null, ?string $note = null): string
    {
        $params = [
            'pa' => trim($upiId),
            'pn' => trim($payeeName) !== '' ? trim($payeeName) : 'Pristine Agro Society',
            'cu' => 'INR',
        ];

        if ($amount !== null && $amount > 0) {
            $params['am'] = number_format($amount, 2, '.', '');
        }

        if ($note !== null && trim($note) !== '') {
            $params['tn'] = substr(trim($note), 0, 80);
        }

        return 'upi://pay?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Update Bank QR settings and optionally replace uploaded QR image.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(array $data, ?UploadedFile $qrImage = null, ?User $actor = null): array
    {
        $old = $this->getBankQrConfig();

        $rawPayload = trim((string) ($data['qr_raw_payload'] ?? ''));
        $parsedPayload = $rawPayload !== '' ? $this->parseUpiUri($rawPayload) : null;

        $upiId = trim((string) ($data['upi_id'] ?? ''));
        if ($upiId === '' && is_array($parsedPayload) && ! empty($parsedPayload['pa'])) {
            $upiId = trim((string) $parsedPayload['pa']);
        }

        $payeeName = trim((string) ($data['payee_name'] ?? ''));
        if ($payeeName === '' && is_array($parsedPayload) && ! empty($parsedPayload['pn'])) {
            $payeeName = trim((string) $parsedPayload['pn']);
        }
        if ($payeeName === '') {
            $payeeName = 'Pristine Agro Co-operative Society';
        }

        Setting::set('pigmi.bank_name', trim((string) ($data['bank_name'] ?? '')), 'string', 'pigmi', 'Bank name displayed on Pigmi QR payment screen');
        Setting::set('pigmi.payee_name', $payeeName, 'string', 'pigmi', 'Payee / Merchant name used in UPI QR URI');
        Setting::set('pigmi.upi_id', $upiId, 'string', 'pigmi', 'Configured Society UPI ID for Pigmi Collection');
        Setting::set('pigmi.qr_enabled', ! empty($data['qr_enabled']), 'boolean', 'pigmi', 'Enable or disable Bank UPI QR payments for Pigmi Collection');
        if (array_key_exists('auto_verify_upi', $data)) {
            Setting::set('pigmi.auto_verify_upi', ! empty($data['auto_verify_upi']), 'boolean', 'pigmi', 'Automatically verify UPI collections at agent submission time');
        }

        if (array_key_exists('qr_raw_payload', $data) && empty($data['remove_qr_image'])) {
            Setting::set('pigmi.qr_raw_payload', $rawPayload, 'string', 'pigmi', 'Decoded raw payload from uploaded default Bank QR image');
        }

        if ($qrImage !== null) {
            $oldPath = (string) Setting::get('pigmi.qr_image_path', '');
            $ext = strtolower($qrImage->getClientOriginalExtension() ?: 'png');
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $ext = 'png';
            }
            $filename = 'bank-qr-'.now()->format('YmdHis').'-'.Str::lower(Str::random(6)).'.'.$ext;
            $storedPath = $qrImage->storeAs('pigmi/qr', $filename, 'public');

            Setting::set('pigmi.qr_image_path', $storedPath, 'string', 'pigmi', 'Uploaded default static Bank QR image path');

            if ($oldPath !== '' && $oldPath !== $storedPath && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        } elseif (! empty($data['remove_qr_image'])) {
            $oldPath = (string) Setting::get('pigmi.qr_image_path', '');
            if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
            Setting::set('pigmi.qr_image_path', '', 'string', 'pigmi');
            Setting::set('pigmi.qr_raw_payload', '', 'string', 'pigmi');
        }

        Setting::clearRuntimeCache();
        $new = $this->getBankQrConfig();

        AuditLog::record(
            event: 'pigmi_bank_qr_updated',
            description: 'Updated Pigmi Bank QR configuration (Bank: '.$new['bank_name'].', UPI: '.($new['upi_id'] ?: 'Not Set').', Enabled: '.($new['qr_enabled'] ? 'Yes' : 'No').').',
            oldValues: [
                'bank_name' => $old['bank_name'],
                'upi_id' => $old['upi_id'],
                'qr_enabled' => $old['qr_enabled'],
                'qr_image_path' => $old['qr_image_path'],
            ],
            newValues: [
                'bank_name' => $new['bank_name'],
                'upi_id' => $new['upi_id'],
                'qr_enabled' => $new['qr_enabled'],
                'qr_image_path' => $new['qr_image_path'],
            ],
            user: $actor
        );

        return $new;
    }
}

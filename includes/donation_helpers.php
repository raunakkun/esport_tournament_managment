<?php
// Shared helpers for the donation system

function donationNo(int $id): string {
    return 'DON-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
}

/* ------------------------------------------------------------------
 * Club info accessors (safe even if constants are missing)
 * ------------------------------------------------------------------ */
function clubName(): string {
    return defined('CLUB_NAME') && CLUB_NAME !== '' ? (string)CLUB_NAME : 'Club';
}
function clubAddress(): string {
    return defined('CLUB_ADDRESS') ? (string)CLUB_ADDRESS : '';
}
function clubEmail(): string {
    return defined('CLUB_EMAIL') ? (string)CLUB_EMAIL : '';
}

/* ------------------------------------------------------------------
 * Number-to-words (Indian numbering) 
 * ------------------------------------------------------------------ */
function inrWords(int $n): string {
    if ($n == 0) return 'Zero';
    $ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten',
             'Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen',
             'Eighteen','Nineteen'];
    $tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $two   = fn($x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x,10)] . ' ' . $ones[$x % 10]);
    $three = fn($x) => trim(($x >= 100 ? $ones[intdiv($x,100)] . ' Hundred ' : '') . $two($x % 100));
    $parts = [];
    foreach ([[10000000,'Crore'],[100000,'Lakh'],[1000,'Thousand']] as [$d,$l]) {
        if ($n >= $d) { $parts[] = $two(intdiv($n,$d)) . ' ' . $l; $n %= $d; }
    }
    if ($n > 0) $parts[] = $three($n);
    return implode(' ', $parts);
}

function amountInWords(float $total): string {
    $rupees = (int)floor($total);
    $paise  = (int)round(($total - $rupees) * 100);
    return inrWords($rupees) . ' Rupees' . ($paise ? ' and ' . inrWords($paise) . ' Paise' : '') . ' Only';
}

/* ------------------------------------------------------------------
 * Razorpay keys - resolve from common constant names
 * ------------------------------------------------------------------ */
function rzpConst(array $names): string {
    foreach ($names as $n) {
        if (defined($n) && constant($n) !== '') return (string)constant($n);
    }
    throw new RuntimeException(
        'Razorpay key constant missing in config.php (expected one of: ' . implode(', ', $names) . ')'
    );
}
function rzpKeyId(): string     { return rzpConst(['RAZORPAY_KEY_ID','RAZORPAY_KEY','RZP_KEY_ID','RAZORPAY_API_KEY']); }
function rzpKeySecret(): string { return rzpConst(['RAZORPAY_KEY_SECRET','RAZORPAY_SECRET','RZP_KEY_SECRET','RAZORPAY_API_SECRET']); }

/* ------------------------------------------------------------------
 * Minimal Razorpay REST call (no SDK needed).
 * Throws RuntimeException only when DONATION_DEBUG is on; returns null on failure.
 * ------------------------------------------------------------------ */
function razorpayCreateOrder(int $amountPaise, string $receipt, array $notes = []): ?array {
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_USERPWD        => rzpKeyId() . ':' . rzpKeySecret(),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode([
            'amount'   => $amountPaise,
            'currency' => 'INR',
            'receipt'  => $receipt,
            'notes'    => $notes,
        ]),
        CURLOPT_TIMEOUT        => 20,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    $data = json_decode((string)$res, true);

    if ($code === 200 && !empty($data['id'])) {
        return $data;
    }

    error_log('[donation] Razorpay order failed, HTTP ' . $code . ' ' . $cerr . ' ' . $res);

    if (jsonDebugOn()) {
        $detail = $data['error']['description'] ?? ($cerr ?: ('HTTP ' . $code));
        throw new RuntimeException('Razorpay: ' . $detail);
    }

    return null;
}
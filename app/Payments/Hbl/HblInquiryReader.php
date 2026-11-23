<?php

namespace App\Payments\Hbl;

use App\Payments\GatewayResult;

/**
 * Turns HBL's answer to a transaction inquiry into our own words (paid / failed / cancelled / pending).
 * Only a status HBL clearly names as a success is "paid"; a word we do not know, or no answer about the order, stays "pending",
 * so a payment is never marked paid by a guess. The words come from config('payments.hbl.*_statuses').
 */
final class HblInquiryReader
{
    /** Keys, in order of preference, that hold the outcome of the payment. */
    private const STATUS_KEYS = ['paymentStatus', 'transactionStatus', 'status', 'orderStatus', 'paymentStatusDescription', 'transactionStatusDescription'];

    private const REF_KEYS = ['invoiceNo2C2P', 'invoiceNo', 'transactionID', 'transactionId', 'controllerInternalID', 'controllerInternalId'];

    /** @param array<string, mixed> $decoded the claims HBL sent back */
    public static function read(array $decoded, string $reference): GatewayResult
    {
        $node = self::findOrder($decoded['response'] ?? $decoded, $reference);
        $statusText = $node ? self::first($node, self::STATUS_KEYS) : null;

        $words = fn (string $key) => array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), explode(',', (string) config("payments.hbl.{$key}"))));
        $status = GatewayResult::PENDING;
        if ($statusText !== null) {
            $t = mb_strtolower(trim($statusText));
            if (in_array($t, $words('paid_statuses'), true)) {
                $status = GatewayResult::PAID;
            } elseif (in_array($t, $words('cancelled_statuses'), true)) {
                $status = GatewayResult::CANCELLED;
            } elseif (in_array($t, $words('failed_statuses'), true)) {
                $status = GatewayResult::FAILED;
            }
        }

        return new GatewayResult(
            $status,
            $reference,
            $node ? self::cents($node) : null,
            $node ? self::first($node, self::REF_KEYS) : null,
            $status === GatewayResult::PAID ? null : (($node ? self::first($node, ['failedReason']) : null) ?? $statusText ?? self::apiMessage($decoded)),
            self::scrub($decoded),
            $statusText,
        );
    }

    /** The part of the answer that is about this order: the first record that carries the order number, else the answer's own data. */
    private static function findOrder(mixed $data, string $reference): ?array
    {
        if (! is_array($data)) {
            return null;
        }
        foreach ($data as $k => $v) {
            if (is_string($k) && strcasecmp($k, 'orderNo') === 0 && is_string($v) && $v === $reference) {
                return $data;
            }
        }
        foreach ($data as $v) {
            if (is_array($v) && ($hit = self::findOrder($v, $reference))) {
                return $hit;
            }
        }

        return null;
    }

    /** The first non-empty text under one of the keys, looked for in the record and in what it holds. */
    private static function first(array $node, array $keys): ?string
    {
        foreach ($keys as $key) {
            foreach ($node as $k => $v) {
                if (is_string($k) && strcasecmp($k, $key) === 0 && is_scalar($v) && trim((string) $v) !== '') {
                    return trim((string) $v);
                }
            }
        }
        foreach ($node as $v) {
            if (is_array($v) && ($hit = self::first($v, $keys)) !== null) {
                return $hit;
            }
        }

        return null;
    }

    /** What the bank says it charged, in cents. */
    private static function cents(array $node): ?int
    {
        $ta = null;
        foreach ($node as $k => $v) {
            if (is_string($k) && strcasecmp($k, 'transactionAmount') === 0 && is_array($v)) {
                $ta = $v;
            }
        }
        foreach ([$ta, $node] as $src) {
            if (! is_array($src)) {
                continue;
            }
            foreach ($src as $k => $v) {
                if (is_string($k) && strcasecmp($k, 'amountText') === 0 && is_scalar($v) && preg_match('/^\d{1,12}$/', (string) $v)) {
                    return (int) $v;   // "000000001500" = 1500 cents
                }
            }
            foreach ($src as $k => $v) {
                if (is_string($k) && strcasecmp($k, 'amount') === 0 && is_numeric($v)) {
                    return (int) round(((float) $v) * 100);
                }
            }
        }

        return null;
    }

    private static function apiMessage(array $decoded): ?string
    {
        $r = $decoded['response']['ApiResponse'] ?? $decoded['response']['apiResponse'] ?? null;
        $m = is_array($r) ? trim(($r['ResponseCode'] ?? $r['responseCode'] ?? '').' '.($r['ResponseDescription'] ?? $r['responseDescription'] ?? '')) : '';

        return $m !== '' ? $m : null;
    }

    /** The answer, kept for the payment's log, without anything that looks like card data. */
    public static function scrub(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match('/card(?!.*(type|scheme|brand))|pan|cvv|cvc|secret|token/i', $k) && ! preg_match('/^(iat|nbf|exp)$/', $k)) {
                $out[$k] = '[hidden]';
            } else {
                $out[$k] = is_array($v) ? self::scrub($v) : $v;
            }
        }

        return $out;
    }
}

<?php
/**
 * AURUM Core — Centralized E.164 Phone Normalization, Validation & Lookup Utility.
 *
 * Ensures consistent formatting (+998 XX XXX XX XX / +E164), strict validation,
 * duplicate phone detection, and reliable phone-based login lookup across
 * Registration, Login, Profile Updates, Inquiries, and Checkout.
 */

namespace Aurum\Core\Auth;

use WP_User;

if (!defined('ABSPATH')) {
    exit;
}

final class PhoneNormalizer {
    /**
     * Determine whether an identifier looks like a phone number (no letters/@, >= 7 digits).
     */
    public static function is_phone_like(string $input): bool {
        $trimmed = trim($input);
        if ($trimmed === '' || strpos($trimmed, '@') !== false || preg_match('/[a-zA-Z]/', $trimmed)) {
            return false;
        }
        if (!preg_match('/^\+?[\d\s\-().]+$/', $trimmed)) {
            return false;
        }
        $digits = preg_replace('/\D+/', '', $trimmed);
        return strlen((string) $digits) >= 7 && strlen((string) $digits) <= 15;
    }

    /**
     * Validate and normalize any phone string to canonical E.164 and human display format.
     *
     * @return array{valid:bool, empty:bool, e164:string, display:string, digits:string, error:string}
     */
    public static function normalize(string $raw): array {
        $trimmed = trim(preg_replace('/\s+/', ' ', $raw));
        if ($trimmed === '') {
            return [
                'valid'   => true,
                'empty'   => true,
                'e164'    => '',
                'display' => '',
                'digits'  => '',
                'error'   => '',
            ];
        }

        // Only allow leading optional '+' followed by digits, spaces, hyphens, parentheses, or dots
        if (!preg_match('/^\+?[\d\s\-().]+$/', $trimmed)) {
            return [
                'valid'   => false,
                'empty'   => false,
                'e164'    => '',
                'display' => '',
                'digits'  => '',
                'error'   => 'Please enter a valid phone number using digits only (e.g. +998 90 123 45 67).',
            ];
        }

        $has_plus = str_starts_with($trimmed, '+');
        $digits   = (string) preg_replace('/\D+/', '', $trimmed);

        if (!$has_plus && str_starts_with($digits, '00') && strlen($digits) >= 9) {
            $digits   = substr($digits, 2);
            $has_plus = true;
        } elseif (!$has_plus && strlen($digits) === 9 && preg_match('/^[1-9]\d{8}$/', $digits)) {
            // Local Uzbekistan 9-digit format (e.g. 90 123 45 67 or 71 205 22 22)
            $digits = '998' . $digits;
        } elseif (!$has_plus && strlen($digits) === 10 && preg_match('/^0[1-9]\d{8}$/', $digits)) {
            // Domestic trunk-0 format (e.g. 090 123 45 67)
            $digits = '998' . substr($digits, 1);
        }

        if (!preg_match('/^[1-9]\d{6,14}$/', $digits)) {
            return [
                'valid'   => false,
                'empty'   => false,
                'e164'    => '',
                'display' => '',
                'digits'  => '',
                'error'   => 'Phone number must be between 7 and 15 digits (e.g. +998 90 123 45 67).',
            ];
        }

        // Strict length enforcement for Uzbekistan country code (+998 + 9 subscriber digits)
        if (str_starts_with($digits, '998') && !preg_match('/^998[1-9]\d{8}$/', $digits)) {
            return [
                'valid'   => false,
                'empty'   => false,
                'e164'    => '',
                'display' => '',
                'digits'  => '',
                'error'   => 'Uzbekistan phone numbers must include +998 followed by 9 digits (e.g. +998 90 123 45 67).',
            ];
        }

        // Reject trivial repeated-digit junk numbers (e.g. 00000000, +998999999999? allow real unless all-same >=7)
        if (preg_match('/^(\d)\1{6,}$/', $digits) || preg_match('/^998(\d)\1{8}$/', $digits)) {
            return [
                'valid'   => false,
                'empty'   => false,
                'e164'    => '',
                'display' => '',
                'digits'  => '',
                'error'   => 'Please enter a genuine, reachable phone number.',
            ];
        }

        $e164    = '+' . $digits;
        $display = self::format_display($digits);

        return [
            'valid'   => true,
            'empty'   => false,
            'e164'    => $e164,
            'display' => $display,
            'digits'  => $digits,
            'error'   => '',
        ];
    }

    public static function format_display(string $digits): string {
        if (preg_match('/^998(\d{2})(\d{3})(\d{2})(\d{2})$/', $digits, $m)) {
            return '+998 ' . $m[1] . ' ' . $m[2] . ' ' . $m[3] . ' ' . $m[4];
        }
        return '+' . $digits;
    }

    /**
     * Find a WordPress user matching a phone number regardless of formatting differences.
     */
    public static function find_user_by_phone(string $raw, int $exclude_user_id = 0): ?WP_User {
        $norm = self::normalize($raw);
        if (!$norm['valid'] || $norm['empty']) {
            return null;
        }
        $e164 = $norm['e164'];

        global $wpdb;
        // 1. Fast indexed lookup on canonical _jl_phone_e164
        $uid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_jl_phone_e164' AND meta_value = %s AND user_id != %d ORDER BY user_id ASC LIMIT 1",
            $e164,
            $exclude_user_id
        ));
        if ($uid > 0) {
            $u = get_userdata($uid);
            if ($u instanceof WP_User) {
                return $u;
            }
        }

        // 2. Legacy formatted phone fallback in billing_phone / _jl_phone
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ('billing_phone', '_jl_phone') AND meta_value != '' AND user_id != %d",
            $exclude_user_id
        ), ARRAY_A);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $cand = self::normalize((string) ($row['meta_value'] ?? ''));
                if ($cand['valid'] && !$cand['empty'] && $cand['e164'] === $e164) {
                    $u = get_userdata((int) $row['user_id']);
                    if ($u instanceof WP_User) {
                        update_user_meta((int) $u->ID, '_jl_phone_e164', $e164);
                        return $u;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Persist canonical E.164 and human display phone fields cleanly onto a WordPress user.
     */
    public static function sync_user_phone(int $user_id, string $raw_phone): string {
        $norm = self::normalize($raw_phone);
        if (!$norm['valid']) {
            return '';
        }
        if ($norm['empty']) {
            delete_user_meta($user_id, '_jl_phone_e164');
            update_user_meta($user_id, '_jl_phone', '');
            update_user_meta($user_id, 'billing_phone', '');
            return '';
        }
        update_user_meta($user_id, '_jl_phone_e164', $norm['e164']);
        update_user_meta($user_id, '_jl_phone', $norm['display']);
        update_user_meta($user_id, 'billing_phone', $norm['display']);
        return $norm['display'];
    }
}

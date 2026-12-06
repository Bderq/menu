<?php

namespace App\Mcp\Support;

use App\Services\Mcp\ChangePlan;

class PlanRenderer
{
    private const MAX_TABLE_ROWS = 60;

    public static function clean(mixed $v): string
    {
        return trim(str_replace(['|', "\r", "\n"], ['/', ' ', ' '], (string) $v));
    }

    public static function fmtValue(string $field, mixed $v): string
    {
        if ($v === null) {
            return '—';
        }

        return match ($field) {
            'price' => number_format((float) $v, 2, '.', '').' TL',
            'is_active' => $v ? 'aktif' : 'pasif',
            default => (string) $v,
        };
    }

    /** Planın Markdown dökümü (önizleme ve geri alma önizlemesi için ortak). */
    public static function table(ChangePlan $plan): string
    {
        $out = [];

        foreach ($plan->notes as $note) {
            $out[] = '- '.self::clean($note);
        }

        if ($plan->changes !== []) {
            $out[] = '';
            $out[] = '| Ürün | Mağaza | Porsiyon | Alan | Eski → Yeni |';
            $out[] = '|---|---|---|---|---|';

            foreach (array_slice($plan->changes, 0, self::MAX_TABLE_ROWS) as $c) {
                $diff = self::fmtValue($c['field'], $c['before'] ?? null).' → '.self::fmtValue($c['field'], $c['after'] ?? null);
                if (isset($c['percent'])) {
                    $diff .= sprintf(' (%+.1f%%)', $c['percent']);
                }
                if (! empty($c['note'])) {
                    $diff .= ' ['.self::clean($c['note']).']';
                }
                $out[] = sprintf('| %s | %s | %s | %s | %s |',
                    self::clean($c['product'] ?? '?'), self::clean($c['store'] ?? '?'),
                    self::clean($c['portion'] ?? '-'), $c['field'], $diff);
            }

            if (count($plan->changes) > self::MAX_TABLE_ROWS) {
                $out[] = '';
                $out[] = '_… ve '.(count($plan->changes) - self::MAX_TABLE_ROWS).' satır daha (tablo kısaltıldı)._';
            }
        }

        $out[] = '';
        $out[] = '**Etkilenecek toplam satır: '.count($plan->changes).'**';

        if ($plan->skipped !== []) {
            $out[] = '';
            $out[] = 'Atlananlar ('.count($plan->skipped).'):';
            foreach (array_slice($plan->skipped, 0, 25) as $s) {
                $out[] = '- '.self::clean($s);
            }
            if (count($plan->skipped) > 25) {
                $out[] = '- … +'.(count($plan->skipped) - 25).' daha';
            }
        }

        if ($plan->warnings !== []) {
            $out[] = '';
            $out[] = 'UYARILAR:';
            foreach (array_slice($plan->warnings, 0, 40) as $w) {
                $out[] = '- '.self::clean($w);
            }
            if (count($plan->warnings) > 40) {
                $out[] = '- … +'.(count($plan->warnings) - 40).' uyarı daha';
            }
        }

        if ($plan->errors !== []) {
            $out[] = '';
            $out[] = '⛔ ENGELLEYİCİ SORUNLAR (onay token\'ı verilmez / uygulanamaz):';
            foreach (array_slice($plan->errors, 0, 40) as $e) {
                $out[] = '- '.self::clean($e);
            }
        }

        return implode("\n", $out);
    }
}

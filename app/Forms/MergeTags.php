<?php

namespace App\Forms;

use App\Models\FormSubmission;
use App\Models\Setting;

/** {field_name}, {all_fields}, {form_name}, {entry_id}, {entry_url}, {site_name}, {date}, {admin_email}... in subjects and messages. */
class MergeTags
{
    public static function adminEmail(): string
    {
        return (string) (Setting::where('key', 'staff_notification_email')->value('value') ?: config('mail.from.address'));
    }

    /** @return array<string,string> tag => value (values are plain text) */
    public static function values(FormSubmission $s): array
    {
        $tags = [
            '{form_name}' => (string) $s->form?->name,
            '{entry_id}' => (string) $s->id,
            '{entry_url}' => url('/admin/form-submissions/'.$s->id),
            '{site_name}' => config('app.name'),
            '{date}' => $s->created_at?->format('M j, Y H:i') ?? '',
            '{ip}' => (string) $s->ip,
            '{source_url}' => (string) $s->source_url,
            '{admin_email}' => self::adminEmail(),
        ];
        foreach ($s->fields ?? [] as $f) {
            $tags['{'.$f['name'].'}'] = (string) ($f['display'] ?? '');
        }

        return $tags;
    }

    public static function render(string $text, FormSubmission $s, bool $html = false): string
    {
        $values = self::values($s);
        if ($html) {
            $values = array_map(fn ($v) => nl2br(e($v)), $values);
            $values['{all_fields}'] = self::allFieldsTable($s);
        } else {
            $values['{all_fields}'] = collect($s->fields ?? [])->map(fn ($f) => $f['label'].': '.($f['display'] ?? ''))->implode("\n");
        }

        return strtr($text, $values);
    }

    public static function allFieldsTable(FormSubmission $s): string
    {
        $rows = collect($s->fields ?? [])->reject(fn ($f) => $f['type'] === 'hidden' && ($f['display'] ?? '') === '')->map(fn ($f) => '<tr>'
            .'<td style="padding:8px 12px;border-bottom:1px solid #e4e4e4;font-weight:600;vertical-align:top;width:34%">'.e($f['label']).'</td>'
            .'<td style="padding:8px 12px;border-bottom:1px solid #e4e4e4;vertical-align:top">'.nl2br(e($f['display'] ?? '')).'</td></tr>')->implode('');

        return '<table style="width:100%;border-collapse:collapse;font-size:14px;line-height:20px">'.$rows.'</table>';
    }
}

<?php

namespace App\Filament\AvatarProviders;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class LocalAvatarProvider implements AvatarProvider
{
    /**
     * توليد أيقونة المستخدم محلياً بصيغة SVG (يعمل بدون إنترنت وبسرعة فورية دون إرسال اسم المستخدم لموقع خارجي)
     */
    public function get(Model | Authenticatable $record): string
    {
        $rawName = trim((string) Filament::getNameForDefaultAvatar($record));
        $segments = array_values(array_filter(preg_split('/\s+/u', $rawName) ?: []));

        $initials = '';
        foreach (array_slice($segments, 0, 2) as $segment) {
            $clean = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment);
            if ($clean !== '') {
                $initials .= mb_substr($clean, 0, 1, 'UTF-8');
            }
        }

        if ($initials === '') {
            $initials = 'م';
        }

        $safeInitials = htmlspecialchars($initials, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
            .'<rect width="64" height="64" rx="32" fill="#1B365D"/>'
            .'<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#FFFFFF" '
            .'font-family="Segoe UI, Tahoma, Arial, sans-serif" font-size="24" font-weight="700">'
            .$safeInitials
            .'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}

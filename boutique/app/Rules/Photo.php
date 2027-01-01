<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Une photo que le serveur sait lire, avec un message qui dit quoi faire.
 * Les téléphones récents enregistrent parfois en HEIC, et jusqu'à 200 mégapixels.
 */
class Photo implements ValidationRule
{
    /** Au-delà, décoder l'image prendrait trop de mémoire (serveur de 1 Go). Le navigateur allège déjà avant l'envoi. */
    public const MAX_PIXELS = 52_000_000;

    /** @return list<mixed> */
    public static function rules(): array
    {
        return ['bail', 'file', new self, 'mimes:jpeg,jpg,png,webp', 'max:8192'];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return; // message « uploaded »
        }
        if (in_array($value->getMimeType(), ['image/heic', 'image/heif'], true) || preg_match('/\.hei[cf]$/i', $value->getClientOriginalName())) {
            $fail('Cette photo est au format HEIC. Dans les réglages de votre appareil photo, choisissez « JPG », ou envoyez une capture d\'écran de la photo.');

            return;
        }
        $size = @getimagesize($value->getRealPath());
        if (! $size) {
            $fail('Ce fichier n\'est pas une photo.');
        } elseif ($size[0] * $size[1] > self::MAX_PIXELS) {
            $fail('Cette photo est trop grande. Envoyez-en une capture d\'écran, ou baissez la taille dans votre appareil photo.');
        }
    }
}

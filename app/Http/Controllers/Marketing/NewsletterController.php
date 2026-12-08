<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    /** Inscrever e-mail na newsletter. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email:rfc', 'max:160'],
            'consent' => ['required', 'accepted'],
        ], [
            'consent.accepted' => 'Confirme que deseja receber e-mails da GUINU.',
        ]);

        $email = strtolower(trim($request->input('email')));
        $exists = NewsletterSubscriber::where('email', $email)->exists();

        if (! $exists) {
            NewsletterSubscriber::create([
                'email' => $email,
                'consent_at' => now(),
                'source' => 'home',
            ]);
        }

        return response()->json(['data' => ['alreadySubscribed' => $exists]]);
    }
}

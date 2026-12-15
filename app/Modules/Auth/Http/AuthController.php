<?php

namespace App\Modules\Auth\Http;

use App\Http\Controllers\Controller;
use App\Modules\Auth\AuthChannel;
use App\Modules\Auth\AuthSession;
use App\Modules\Auth\AuthSessions;
use App\Modules\Auth\JwtTokens;
use App\Modules\Auth\LoginChallenges;
use App\Modules\Auth\PasswordLogin;
use App\Modules\Telegram\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    /**
     * Set the services used for Telegram login and API sessions.
     */
    public function __construct(
        private readonly LoginChallenges $challenges,
        private readonly AuthSessions $sessions,
        private readonly TelegramBot $bot,
        private readonly JwtTokens $jwt,
    ) {}

    /**
     * Exchange valid account credentials for the standard API token pair.
     */
    public function passwordLogin(Request $request, PasswordLogin $login): JsonResponse
    {
        $input = Validator::make(PasswordCredentials::from($request), [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ])->validate();

        abort_unless($this->jwt->ready(), 503, 'Token issuance is currently unavailable.');

        $tokens = $login->attempt($input['email'], $input['password']);

        abort_if($tokens === null, 401, 'The email or password is invalid.');

        return $this->tokenResponse($request, $tokens);
    }

    /**
     * Return the delivery link and the client verifier for the new challenge.
     */
    public function start(): JsonResponse
    {
        abort_unless($this->bot->ready() && $this->bot->canCreateStartLink() && $this->jwt->ready(), 503, 'Telegram sign-in is currently unavailable.');

        $challenge = $this->challenges->start(AuthChannel::Telegram);
        $challenge['telegram_url'] = $this->bot->startUrl($challenge['challenge_id']);

        return response()->json($challenge, 201)
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Invalidate a sign-in attempt without disclosing whether it was open.
     */
    public function cancel(Request $request, string $challenge): Response
    {
        $input = $request->validate(['verifier' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/']]);
        $this->challenges->cancel(strtolower($challenge), $input['verifier']);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    /**
     * Exchange a verified single-use code for the regular API session.
     */
    public function verify(Request $request, string $challenge): JsonResponse
    {
        $input = $request->validate([
            'verifier' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ]);

        abort_unless($this->jwt->ready(), 503, 'Token issuance is currently unavailable.');

        $tokens = $this->challenges->verify(strtolower($challenge), $input['verifier'], $input['code']);

        if ($tokens === null) {
            throw ValidationException::withMessages(['code' => 'The sign-in code or challenge is invalid or expired.']);
        }

        return $this->tokenResponse($request, $tokens);
    }

    /**
     * Browser requests retrieve the refresh credential from the encrypted session.
     */
    public function refresh(Request $request): JsonResponse
    {
        $secret = $request->hasSession()
            ? $request->session()->get('monitor.refresh')
            : $request->validate(['refresh_token' => ['required', 'string', 'max:101']])['refresh_token'];
        abort_unless(is_string($secret), 401, 'Sign in again.');

        abort_unless($this->jwt->ready(), 503, 'Token issuance is currently unavailable.');

        $tokens = $this->sessions->refresh($secret);

        abort_if($tokens === null, 401, 'The refresh token is invalid or expired.');

        return $this->tokenResponse($request, $tokens);
    }

    /**
     * Keep the JSON token pair for stateless clients. The monitor receives only access.
     *
     * @param  array{token_type:string,access_token:string,expires_in:int,refresh_token:string,refresh_expires_at:string}  $tokens
     */
    private function tokenResponse(Request $request, array $tokens): JsonResponse
    {
        if ($request->hasSession()) {
            if (!$request->routeIs('api.v1.auth.refresh')) {
                $request->session()->regenerate(true);
            }
            $request->session()->put('monitor.refresh', $tokens['refresh_token']);
            unset($tokens['refresh_token']);
        }

        return response()->json($tokens)->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        return new AuthenticatedUserResource($request->user('api'))->response()
            ->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): Response
    {
        $this->sessions->revoke($request->attributes->get(AuthSession::class));
        if ($request->hasSession()) {
            $request->session()->invalidate();
        }

        return response()->noContent();
    }
}

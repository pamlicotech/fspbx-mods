<?php

namespace App\Console\Commands;

use App\Models\Extensions;
use App\Models\MobileAppUsers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Services\RingotelApiService;
use App\Models\MobileAppPasswordResetLinks;
use App\Jobs\SendAppCredentials;

class MobileAppMenu extends Command
{
    protected $signature = 'mobile-app:menu
        {action}
        {domain}
        {caller}
        {target?}';

    protected $description =
        'Telephone mobile app self-service management';

    public function handle(): int
    {
        try {
            if (!in_array(
                $this->argument('action'),
                ['status', 'reset', 'request'],
                true
            )) {
                return $this->result('invalid_action');
            }

            $domainUuid = (string) $this->argument('domain');
            $callerNumber = (string) $this->argument('caller');
            $targetNumber = (string) (
                $this->argument('target') ?: $callerNumber
            );

            if (
                !preg_match('/^[a-f0-9-]{36}$/i', $domainUuid) ||
                !preg_match('/^[0-9]{1,12}$/', $callerNumber) ||
                !preg_match('/^[0-9]{1,12}$/', $targetNumber)
            ) {
                return $this->result('invalid_request');
            }

            $caller = Extensions::query()
                ->where('domain_uuid', $domainUuid)
                ->where('extension', $callerNumber)
                ->where('enabled', 'true')
                ->first();

            if (!$caller || $caller->suspended) {
                return $this->result('access_denied');
            }

            if (
                $callerNumber !== $targetNumber &&
                get_domain_setting(
                    'in_call_menu_allow_other_extensions',
                    $domainUuid
                ) !== 'true'
            ) {
                return $this->result('access_denied');
            }

            if ($this->argument('action') === 'reset') {
                $denial = $this->authorizePasswordReset($domainUuid, $caller);

                if ($denial !== null) {
                    return $denial;
                }
            }

            $target = Extensions::query()
                ->where('domain_uuid', $domainUuid)
                ->where('extension', $targetNumber)
                ->where('enabled', 'true')
                ->with(['voicemail' => function ($query) use ($domainUuid) {
                    $query->where('domain_uuid', $domainUuid);
                }])
                ->first();

            if (!$target) {
                return $this->result('extension_not_found');
            }

            if ($target->suspended) {
                return $this->result('extension_suspended');
            }

            $mobile = MobileAppUsers::query()
                ->where('domain_uuid', $domainUuid)
                ->where('extension_uuid', $target->extension_uuid)
                ->first();

            $email = $target->email;

            $emailConfigured = is_string($email) &&
                filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

            if (!$mobile) {
                $status = 'not_subscribed';
            } elseif ((int) $mobile->status === 1) {
                $status = 'active';
            } else {
                $status = 'inactive';
            }

            if ($this->argument('action') === 'reset') {
                return $this->resetMobilePassword(
                    $domainUuid,
                    $caller,
                    $target,
                    $mobile,
                    $emailConfigured
                );
            }

            if ($this->argument('action') === 'request') {
                if ($status !== 'not_subscribed') {
                    return $this->result('subscription_exists');
                }

                $recordingId = trim((string) fgets(STDIN, 128));

                $supportOnly = str_starts_with($recordingId, 'prepare-support:');

                if ($supportOnly || str_starts_with($recordingId, 'prepare:')) {
                    $prepared = app(
                        \App\Services\MobileApp\SubscriptionRequestService::class
                    )->prepare(
                        $domainUuid,
                        $caller,
                        $target,
                        substr($recordingId, $supportOnly ? 16 : 8),
                        $supportOnly
                    );

                    return $this->result(
                        $prepared['status'],
                        array_diff_key(
                            $prepared,
                            ['status' => true]
                        )
                    );
                }


                $result = app(
                    \App\Services\MobileApp\SubscriptionRequestService::class
                )->submit(
                    $domainUuid,
                    $caller,
                    $target,
                    $recordingId
                );

                return $this->result($result);
            }

            return $this->result($status, [
                'caller_uuid' => $caller->extension_uuid,
                'domain_name' => DB::table('v_domains')
                    ->where('domain_uuid', $domainUuid)
                    ->value('domain_name'),
                'caller' => $callerNumber,
                'target' => $targetNumber,
                'email_configured' => $emailConfigured,
                'menu_enabled' => get_domain_setting(
                    'in_call_menu_enabled',
                    $domainUuid
                ) === 'true',
                'allow_missing_sip_identity' => get_domain_setting(
                    'in_call_menu_allow_missing_sip_identity',
                    $domainUuid
                ) === 'true',
                'reset_enabled' => get_domain_setting(
                    'in_call_menu_password_reset_enabled',
                    $domainUuid
                ) === 'true',
                'request_enabled' => get_domain_setting(
                    'in_call_menu_subscription_request_enabled',
                    $domainUuid
                ) === 'true',
                'record_seconds' => max(5, min(30, (int) (
                    get_domain_setting(
                        'in_call_menu_record_authorization_max_seconds',
                        $domainUuid
                    ) ?: 30
                ))),
                'pin_attempts' => max(1, min(3, (int) (
                    get_domain_setting(
                        'in_call_menu_max_pin_attempts',
                        $domainUuid
                    ) ?: 3
                ))),
                'record_playback' => get_domain_setting(
                    'in_call_menu_record_authorization_playback',
                    $domainUuid
                ) === 'true',
                'monthly_price' => get_domain_setting(
                    'in_call_menu_mobile_monthly_price',
                    $domainUuid
                ),
            ]);
        } catch (\Throwable $e) {
            return $this->result('internal_error');
        }
    }


    protected function authorizePasswordReset(string $domainUuid, $caller): ?int
    {
        if (
            get_domain_setting(
                'in_call_menu_enabled',
                $domainUuid
            ) !== 'true' ||
            get_domain_setting(
                'in_call_menu_password_reset_enabled',
                $domainUuid
            ) !== 'true'
        ) {
            return $this->result('reset_disabled');
        }

        $configuredPin = (string) get_domain_setting(
            'in_call_menu_mobile_password_reset',
            $domainUuid
        );

        if (
            !preg_match('/^[0-9]{6,20}$/D', $configuredPin) ||
            $configuredPin === '920383'
        ) {
            return $this->result('reset_disabled');
        }

        $pin = trim((string) fgets(STDIN, 64));

        $limit = max(1, min(3, (int) (
            get_domain_setting(
                'in_call_menu_max_pin_attempts',
                $domainUuid
            ) ?: 3
        )));

        $attemptKey = 'mobile-app-pin:' .
            $domainUuid . ':' . $caller->extension_uuid;

        $domainKey = 'mobile-app-pin-domain:' . $domainUuid;

        $lock = Cache::store('redis')->lock(
            'mobile-app-auth:' . $domainUuid,
            15
        );

        if (!$lock->get()) {
            return $this->result('rate_limited');
        }

        try {
            if (
                RateLimiter::tooManyAttempts($attemptKey, $limit) ||
                RateLimiter::tooManyAttempts($domainKey, 15)
            ) {
                return $this->result('rate_limited');
            }

            if (!hash_equals($configuredPin, $pin)) {
                RateLimiter::hit($attemptKey, 900);
                RateLimiter::hit($domainKey, 900);

                logger()->warning('Mobile app reset PIN rejected', [
                    'domain_uuid' => $domainUuid,
                    'caller_uuid' => $caller->extension_uuid,
                ]);

                return $this->result('invalid_pin');
            }

            RateLimiter::clear($attemptKey);
        } finally {
            $lock->release();
        }

        return null;
    }

    protected function resetMobilePassword(
        string $domainUuid,
        $caller,
        $target,
        $mobile,
        bool $emailConfigured
    ): int {
        if (
            !$mobile ||
            (int) $mobile->status !== 1 ||
            empty($mobile->org_id) ||
            empty($mobile->user_id)
        ) {
            return $this->result('not_active');
        }

        if (!$emailConfigured) {
            return $this->result('no_email');
        }

        $resetKey = 'mobile-app-reset:' .
            $domainUuid . ':' . $target->extension_uuid;

        $resetLock = Cache::store('redis')->lock(
            $resetKey . ':lock',
            120
        );

        if (!$resetLock->get()) {
            return $this->result('rate_limited');
        }

        try {
            if (RateLimiter::tooManyAttempts($resetKey, 1)) {
                return $this->result('rate_limited');
            }

            RateLimiter::hit($resetKey, 300);

            $hidePassword = get_domain_setting(
                'dont_send_user_credentials',
                $domainUuid
            ) === 'true';

            $user = app(RingotelApiService::class)
                ->resetPassword([
                    'org_id' => $mobile->org_id,
                    'user_id' => $mobile->user_id,
                    'noemail' => true,
                ]);

            if (!is_array($user) || empty($user)) {
                return $this->result('reset_failed');
            }

            $user['email'] = $target->email;
            $user['domain_uuid'] = $domainUuid;

            if ($hidePassword) {
                $passwordToken = Str::random(40);

                DB::transaction(function () use (
                    $target,
                    $user,
                    $passwordToken
                ) {
                    MobileAppPasswordResetLinks::where(
                        'extension_uuid',
                        $target->extension_uuid
                    )->delete();

                    $link = new MobileAppPasswordResetLinks();
                    $link->token = $passwordToken;
                    $link->extension_uuid = $target->extension_uuid;
                    $link->domain = $user['domain'];
                    $link->save();
                });

                $user['password_url'] = route(
                    'appsGetPasswordByToken',
                    $passwordToken
                );

                unset($user['password']);
            }

            SendAppCredentials::dispatch($user)
                ->onQueue('emails');

            logger()->info('Mobile app password reset queued email', [
                'domain_uuid' => $domainUuid,
                'caller_uuid' => $caller->extension_uuid,
                'target_uuid' => $target->extension_uuid,
            ]);

            return $this->result('reset_success');

        } catch (\Throwable $e) {
            logger()->error('Mobile app telephone reset failed', [
                'domain_uuid' => $domainUuid,
                'caller_uuid' => $caller->extension_uuid,
                'target_uuid' => $target->extension_uuid,
                'exception_type' => get_class($e),
            ]);

            return $this->result('reset_failed');
        } finally {
            $resetLock->release();
        }
    }

    protected function result(
        string $status,
        array $data = []
    ): int {
        $this->line(json_encode(
            array_merge(['status' => $status], $data)
        ));

        return 0;
    }
}

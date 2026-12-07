<?php

namespace App\Http\Controllers;

use App\Models\MessageSetting;
use App\Models\FourteenIpTrunkingProfile;
use App\Services\Messaging\MessageSettingsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class FourteenIpProfileController extends Controller
{
    public function manage(Request $request, MessageSetting $setting)
    {
        abort_unless(
            $setting->domain_uuid
            && MessageSettingsAccess::canManage($setting->domain_uuid),
            403
        );

        $data = $request->validate([
            'action' => 'required|in:list,create,update,assign',
            'profile_uuid' => 'nullable|uuid',
            'name' => 'nullable|string|max:150',
            'api_token' => 'nullable|string|max:4096',
            'enabled' => 'nullable|boolean',
        ]);

        try {
            return DB::transaction(function () use ($setting, $data) {
                $item = MessageSetting::whereKey($setting->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $item->domain_uuid
                    && MessageSettingsAccess::canManage($item->domain_uuid),
                    403
                );

                abort_unless($item->carrier === '14ip', 422);

                $domain = $item->domain_uuid;

                $profiles = FourteenIpTrunkingProfile::where(
                    'domain_uuid', $domain
                );

                $action = $data['action'];

                if ($action === 'create') {
                    $name = trim($data['name'] ?? '');
                    $token = trim($data['api_token'] ?? '');

                    abort_if($name === '' || $token === '', 422,
                        'Profile name and API token are required.');

                    abort_if(
                        (clone $profiles)->where('name', $name)->exists(),
                        422,
                        'A profile with this name already exists.'
                    );

                    $profile = new FourteenIpTrunkingProfile();
                    $profile->domain_uuid = $domain;
                    $profile->name = $name;
                    $profile->api_token = $token;
                    $profile->enabled = $data['enabled'] ?? true;
                    $profile->save();

                    $item->fourteenip_profile_uuid = $profile->profile_uuid;
                    $item->save();
                }

                if ($action === 'update') {
                    $profile = (clone $profiles)
                        ->where('profile_uuid', $data['profile_uuid'] ?? null)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $name = trim($data['name'] ?? '');

                    abort_if($name === '', 422, 'Profile name is required.');

                    abort_if(
                        (clone $profiles)
                            ->where('name', $name)
                            ->where('profile_uuid', '!=', $profile->profile_uuid)
                            ->exists(),
                        422,
                        'A profile with this name already exists.'
                    );

                    $profile->name = $name;

                    if (!empty($data['api_token'])) {
                        $profile->api_token = trim($data['api_token']);
                    }

                    if (isset($data['enabled'])) {
                        $profile->enabled = $data['enabled'];
                    }

                    $profile->save();
                }

                if ($action === 'assign') {
                    $uuid = $data['profile_uuid'] ?? null;

                    if ($uuid !== null) {
                        $profile = (clone $profiles)
                            ->where('profile_uuid', $uuid)
                            ->firstOrFail();
                    }

                    $item->fourteenip_profile_uuid = $uuid;
                    $item->save();
                }

                return response()->json([
                    'assigned_profile_uuid' => $item->fourteenip_profile_uuid,

                    'profiles' => (clone $profiles)
                        ->orderBy('name')
                        ->get([
                            'profile_uuid',
                            'name',
                            'enabled',
                            'created_at',
                            'updated_at',
                        ]),
                ])->header('Cache-Control', 'no-store, private');
            });

        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            abort(404);

        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Unable to manage 14IP trunking profiles.'
            ], 500);
        }
    }
}

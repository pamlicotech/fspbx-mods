<?php

namespace App\Console\Commands;

use App\Services\OpenAIService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class GenerateMobileAppPrompts extends Command
{
    protected $signature = 'mobile-app:generate-prompts
        {--force : Regenerate existing audio files}
        {--voice= : Override the default OpenAI voice}';

    protected $description =
        'Generate mobile app telephone announcements';

    public function handle(OpenAIService $openai): int
    {
        $directory =
            '/usr/share/freeswitch/sounds/en/us/pamlicotech/mobile-app';

        $voice = $this->option('voice')
            ?: $openai->getDefaultVoice()
            ?: 'nova';

        $model = OpenAIService::DEFAULT_SPEECH_MODEL;

        $prompts = [
            'welcome' =>
                'Welcome to mobile app management.',

            'active' =>
                'You have an active mobile app subscription.',

            'active_other' =>
                'The requested extension has an active mobile app subscription.',

            'reset_menu' =>
                'To reset the mobile app password and receive new login information by email, press 1. To exit, press 2.',

            'reset_warning' =>
                'Resetting the password may require the mobile app user to sign in again.',

            'enter_pin' =>
                'Please enter your password reset authorization code, followed by the pound key.',

            'invalid_pin' =>
                'The authorization code you entered is incorrect.',

            'access_denied' =>
                'Access denied. Please contact your telephone system administrator.',

            'reset_success' =>
                'The mobile app password has been reset. New login information will be emailed shortly.',

            'no_subscription' =>
                'You do not currently have an active mobile app subscription.',

            'no_subscription_other' =>
                'The requested extension does not currently have an active mobile app subscription.',

            'inactive' =>
                'The mobile app subscription for this extension is currently inactive. Please contact your telephone system administrator.',

            'request_menu' =>
                'To request mobile app access, press 1. To exit, press 2.',

            'billing_warning' =>
                'Activating mobile app access may increase your company’s monthly telephone bill.',

            'billing_confirm' =>
                'If you are authorized to approve additional charges on behalf of your company, press 1. Otherwise, press 2 to cancel.',

            'record_authorization' =>
                'After the tone, please state your first and last name and confirm that you authorize the additional monthly charges for mobile app access for the requested extension. Your recording will be submitted with your request. When finished, press the pound key.',

            'playback' =>
                'Your recorded authorization is as follows.',

            'record_confirm' =>
                'To submit your request, press 1. To record your authorization again, press 2. To cancel, press 3.',

            'recording_invalid' =>
                'Your authorization recording was not received. Please try again.',

            'request_success' =>
                'Your mobile app request and recorded authorization have been submitted to our support team for review. You will be contacted regarding activation.',

            'duplicate_request' =>
                'A mobile app request has recently been submitted for this extension. Please allow time for your request to be processed.',

            'invalid_extension' =>
                'The requested extension could not be located.',

            'no_email' =>
                'No email address has been configured for this extension. Please contact your telephone system administrator.',

            'service_error' =>
                'Your request could not be completed at this time. Please contact your telephone system administrator.',

            'reset_disabled' =>
                'Telephone password resets are currently unavailable. Please contact your telephone system administrator.',

            'request_disabled' =>
                'Telephone subscription requests are currently unavailable. Please contact your telephone system administrator.',

            'disabled' =>
                'Mobile app self-service is currently unavailable.',

            'invalid_selection' =>
                'That selection was not recognized. Please try again.',

            'goodbye' =>
                'Thank you. Goodbye.',
        ];

        if (!is_dir($directory)) {
            $this->error('Audio directory does not exist.');
            return 1;
        }

        if (!is_writable($directory)) {
            $this->error('Audio directory is not writable.');
            return 1;
        }

        $this->info("Model: {$model}");
        $this->info("Voice: {$voice}");
        $this->info("Directory: {$directory}");

        $generated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($prompts as $name => $text) {
            $destination = "{$directory}/{$name}.wav";

            if (
                is_file($destination) &&
                filesize($destination) > 44 &&
                !$this->option('force')
            ) {
                $this->line("SKIPPED: {$name}");
                $skipped++;
                continue;
            }

            $temporary = null;

            try {
                $temporary = tempnam(
                    $directory,
                    '.mobile-prompt-'
                );

                if ($temporary === false) {
                    throw new \RuntimeException(
                        'Cannot create temporary file'
                    );
                }

                $this->line("GENERATING: {$name}");

                $audio = $openai->textToSpeech(
                    $model,
                    $text,
                    $voice,
                    'wav',
                    '1.0'
                );

                $result = Process::timeout(30)
                    ->input($audio)
                    ->run([
                        '/usr/bin/ffmpeg',
                        '-nostdin',
                        '-hide_banner',
                        '-loglevel', 'error',
                        '-y',
                        '-i', 'pipe:0',
                        ...($name === 'welcome'
                            ? ['-af', 'adelay=1000:all=1']
                            : []),
                        '-ar', '8000',
                        '-ac', '1',
                        '-c:a', 'pcm_s16le',
                        '-f', 'wav',
                        $temporary
                    ]);

                clearstatcache(true, $temporary);

                if (
                    !$result->successful() ||
                    !is_file($temporary) ||
                    filesize($temporary) <= 44
                ) {
                    throw new \RuntimeException(
                        'Audio conversion failed'
                    );
                }

                chmod($temporary, 0644);

                if (!rename($temporary, $destination)) {
                    throw new \RuntimeException(
                        'Unable to install recording'
                    );
                }

                $this->info("CREATED: {$name}.wav");
                $generated++;

            } catch (\Throwable $e) {
                $this->error(
                    "FAILED: {$name}. Check application logs."
                );
                $failed++;
            } finally {
                if (
                    is_string($temporary) &&
                    is_file($temporary)
                ) {
                    unlink($temporary);
                }
            }
        }

        $this->newLine();
        $this->info("Generated: {$generated}");
        $this->info("Skipped: {$skipped}");
        $this->info("Failed: {$failed}");

        return $failed > 0 ? 1 : 0;
    }
}

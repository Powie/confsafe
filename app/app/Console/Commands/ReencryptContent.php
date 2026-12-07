<?php

namespace App\Console\Commands;

use App\Enums\SecurityEventType;
use App\Models\SecurityEvent;
use App\Security\MasterKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Re-encrypts all encrypted content with the current master key. Run it
 * after moving the old key to CONFSAFE_PREVIOUS_MASTER_KEYS; afterwards the
 * old key can be removed. Safe to run repeatedly.
 */
#[Signature('confsafe:reencrypt {--force : Run without confirmation}')]
#[Description('Re-encrypt object versions and share links with the current master key')]
class ReencryptContent extends Command
{
    public function handle(MasterKey $masterKey): int
    {
        if (! $masterKey->hasPreviousKeys()) {
            $this->warn('CONFSAFE_PREVIOUS_MASTER_KEYS is empty. Content will be re-encrypted with the same key.');
        }

        if (! $this->option('force') && ! $this->confirm('Re-encrypt all encrypted content now?', true)) {
            return self::FAILURE;
        }

        $encrypter = $masterKey->encrypter();
        $failed = 0;

        $reencrypt = function (string $table, string $where) use ($encrypter, &$failed): int {
            $done = 0;

            DB::table($table)->whereRaw($where)->chunkById(200, function ($rows) use ($table, $encrypter, &$done, &$failed): void {
                foreach ($rows as $row) {
                    try {
                        $plaintext = $encrypter->decryptString($row->content);
                    } catch (Throwable) {
                        $failed++;
                        $this->error("{$table} #{$row->id}: cannot be decrypted with the current or previous keys.");

                        continue;
                    }

                    // Query builder on purpose: object versions are immutable as models.
                    DB::table($table)->where('id', $row->id)->update(['content' => $encrypter->encryptString($plaintext)]);
                    $done++;
                }
            });

            return $done;
        };

        $versions = $reencrypt('object_versions', 'is_encrypted = 1');
        $shares = $reencrypt('secret_shares', 'content is not null');

        SecurityEvent::recordByCurrentUser(SecurityEventType::ContentReencrypted, [
            'object_versions' => $versions,
            'secret_shares' => $shares,
            'failed' => $failed,
        ]);

        $this->info("Re-encrypted {$versions} object version(s) and {$shares} share link(s).");

        if ($failed > 0) {
            $this->error("{$failed} record(s) could not be decrypted. Keep the previous keys configured and investigate before removing them.");

            return self::FAILURE;
        }

        $this->line('You can now remove CONFSAFE_PREVIOUS_MASTER_KEYS.');

        return self::SUCCESS;
    }
}

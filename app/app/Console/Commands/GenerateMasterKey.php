<?php

namespace App\Console\Commands;

use App\Security\MasterKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('confsafe:generate-master-key')]
#[Description('Generate a new master key and print it (it is not stored anywhere)')]
class GenerateMasterKey extends Command
{
    public function handle(): int
    {
        $this->line('CONFSAFE_MASTER_KEY='.MasterKey::generate());
        $this->newLine();
        $this->warn('Store this key in your secret store, separate from database backups. Losing it makes encrypted secrets unrecoverable.');

        return self::SUCCESS;
    }
}

<?php

namespace Tests;

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

trait SendsSamples
{
    protected User $clerk;

    protected User $manager;

    protected function setUpSendsSamples(): void
    {
        $this->travelTo('2026-12-20');
        Storage::fake('local');
        config(['invoices.api_token' => 'test-token', 'invoices.ai.enabled' => false]);

        $this->seed(DatabaseSeeder::class);
        $this->clerk = User::firstWhere('email', 'clerk@harborsupply.test');
        $this->manager = User::firstWhere('email', 'manager@harborsupply.test');
    }

    protected function upload(string $file): TestResponse
    {
        return $this->withToken('test-token')->post('/api/invoices', [
            'source' => 'test',
            'file' => UploadedFile::fake()->createWithContent($file, File::get(database_path("samples/{$file}"))),
        ]);
    }

    protected function send(string $file): Invoice
    {
        return Invoice::findOrFail($this->upload($file)->assertAccepted()->json('id'));
    }
}

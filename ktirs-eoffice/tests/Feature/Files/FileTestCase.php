<?php

namespace Tests\Feature\Files;

use App\Enums\Rank;
use App\Models\OfficeFile;
use App\Models\User;
use App\Services\Files\FileService;
use App\Support\Roles;
use Tests\Feature\Documents\DocumentTestCase;

abstract class FileTestCase extends DocumentTestCase
{
    protected User $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->userOfRank(Rank::Staff, ['name' => 'Registry Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::REGISTRY);
    }

    protected function files(): FileService
    {
        return app(FileService::class);
    }

    protected function openFile(array $attributes = []): OfficeFile
    {
        return $this->files()->open(array_merge([
            'title' => 'Revenue policy guidelines',
            'category' => 'policy',
            'classification' => 'open',
            'directorate_id' => $this->a->id,
            'custodian_id' => $this->registry->id,
        ], $attributes), $this->registry)->fresh();
    }
}

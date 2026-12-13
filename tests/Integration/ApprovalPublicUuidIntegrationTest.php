<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\PublicUuid;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalPublicUuidIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_package_models_generate_valid_ulids_without_kinship(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'workspace-one']);

        self::assertTrue(PublicUuid::valid($approval->uuid));
        self::assertSame('uuid', $approval->getRouteKeyName());
        self::assertSame('workspace-one', $approval->workspace_id);
    }

    public function test_explicit_valid_uuid_is_preserved(): void
    {
        $uuid = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
        $approval = Approval::factory()->create([
            'uuid' => $uuid,
            'workspace_id' => 'workspace-one',
        ]);

        self::assertSame($uuid, $approval->fresh()->uuid);
    }

    public function test_invalid_uuid_rejected_during_creation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Approval::factory()->create([
            'uuid' => '01arz3ndektsv4rrffq69g5fav',
            'workspace_id' => 'workspace-one',
        ]);
    }

    public function test_invalid_uuid_change_rejected_on_update(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'workspace-one']);
        $approval->uuid = 'not-a-ulid';

        $this->expectException(InvalidArgumentException::class);
        $approval->save();
    }

    public function test_guarded_model_preserves_mass_assignment_for_existing_attributes(): void
    {
        $approval = new Approval;
        $approval->fill(['workspace_id' => 'workspace-one', 'request_id' => 'req-123']);

        self::assertSame('workspace-one', $approval->workspace_id);
        self::assertSame('req-123', $approval->request_id);
    }

    public function test_query_builder_helper_uses_the_same_public_id_validator(): void
    {
        $columns = PublicColumns::forWorkspace('workspace-one');

        self::assertSame('workspace-one', $columns['workspace_id']);
        self::assertTrue(PublicUuid::valid($columns['uuid']));
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Manufacturer;
use App\Models\ManufacturerMilestone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manufacturer milestones in the Admin Panel (Admin\ManufacturerMilestoneController,
 * /admin/manufacturers/{manufacturer}/milestones/…).
 */
class MilestoneManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function porsche(): Manufacturer
    {
        return Manufacturer::where('slug', 'porsche')->firstOrFail();
    }

    /** The public timeline's years, in page order. */
    private function publicTimelineYears(): array
    {
        preg_match_all('#<span class="font-display text-5xl font-semibold">(\d{4})</span>#', $this->get(route('manufacturers.show', 'porsche'))->getContent(), $matches);

        return $matches[1];
    }

    public function test_guests_and_normal_users_cannot_manage_milestones(): void
    {
        $milestone = $this->porsche()->milestones()->first();

        $this->get(route('admin.manufacturers.milestones.create', 'porsche'))->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())
            ->delete(route('admin.manufacturers.milestones.destroy', ['porsche', $milestone]))
            ->assertForbidden();
        $this->assertModelExists($milestone);
    }

    public function test_a_milestone_is_created_for_the_right_manufacturer_and_appears_in_year_order(): void
    {
        $this->actingAs($this->admin())->get(route('admin.manufacturers.milestones.create', 'porsche'))->assertOk();

        $this->actingAs($this->admin())
            ->post(route('admin.manufacturers.milestones.store', 'porsche'), [
                'year' => 1953, 'title' => 'The 550 Spyder', 'description' => 'A purpose-built mid-engined racer.',
            ])
            ->assertRedirect(route('admin.manufacturers.show', 'porsche'))
            ->assertSessionHas('status', 'Milestone “1953 · The 550 Spyder” added.');

        $milestone = ManufacturerMilestone::where('title', 'The 550 Spyder')->firstOrFail();
        $this->assertTrue($milestone->manufacturer->is($this->porsche()));

        // Between 1948 and 1963 on the public timeline, and positions renumbered 1–7.
        $this->assertSame(['1931', '1948', '1953', '1963', '1970', '2002', '2019'], $this->publicTimelineYears());
        $this->assertSame(range(1, 7), $this->porsche()->milestones()->pluck('sort_order')->all());
    }

    public function test_a_milestone_can_be_edited_and_moves_with_its_year(): void
    {
        $first = $this->porsche()->milestones()->where('year', 1931)->firstOrFail();

        $this->actingAs($this->admin())->get(route('admin.manufacturers.milestones.edit', ['porsche', $first]))
            ->assertOk()
            ->assertSee('value="Engineering begins"', false);

        $this->actingAs($this->admin())
            ->put(route('admin.manufacturers.milestones.update', ['porsche', $first]), [
                'year' => 1975, 'title' => 'Engineering begins', 'description' => $first->description,
            ])
            ->assertRedirect(route('admin.manufacturers.show', 'porsche'))
            ->assertSessionHas('status', 'Milestone saved.');

        $this->assertSame(['1948', '1963', '1970', '1975', '2002', '2019'], $this->publicTimelineYears());
    }

    public function test_a_milestone_can_be_deleted(): void
    {
        $milestone = $this->porsche()->milestones()->where('year', 1970)->firstOrFail();

        $this->actingAs($this->admin())
            ->delete(route('admin.manufacturers.milestones.destroy', ['porsche', $milestone]))
            ->assertRedirect(route('admin.manufacturers.show', 'porsche'))
            ->assertSessionHas('status', 'Milestone deleted.');

        $this->assertModelMissing($milestone);
        $this->assertSame(['1931', '1948', '1963', '2002', '2019'], $this->publicTimelineYears());
        $this->assertSame(range(1, 5), $this->porsche()->milestones()->pluck('sort_order')->all());
    }

    public function test_a_milestone_cannot_be_reached_through_another_manufacturer(): void
    {
        $milestone = $this->porsche()->milestones()->first();

        // scoped() routes: BMW + a Porsche milestone = 404, and nothing changes.
        $this->actingAs($this->admin())->get(route('admin.manufacturers.milestones.edit', ['bmw', $milestone]))->assertNotFound();
        $this->actingAs($this->admin())->delete(route('admin.manufacturers.milestones.destroy', ['bmw', $milestone]))->assertNotFound();
        $this->assertModelExists($milestone);
    }

    public function test_validation(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.manufacturers.milestones.store', 'porsche'), ['year' => 1700, 'title' => '', 'description' => ''])
            ->assertSessionHasErrors(['year', 'title', 'description']);

        $this->actingAs($this->admin())
            ->post(route('admin.manufacturers.milestones.store', 'porsche'), ['year' => 'soon', 'title' => 'X', 'description' => 'Y'])
            ->assertSessionHasErrors(['year']);

        $this->assertSame(6, $this->porsche()->milestones()->count());
    }

    public function test_changes_are_recorded_in_the_activity_log(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.manufacturers.milestones.store', 'porsche'), ['year' => 1953, 'title' => '550 Spyder', 'description' => 'A racer.']);
        $milestone = ManufacturerMilestone::where('title', '550 Spyder')->first();
        $this->actingAs($admin)->put(route('admin.manufacturers.milestones.update', ['porsche', $milestone]), ['year' => 1954, 'title' => '550 Spyder', 'description' => 'A racer.']);
        $this->actingAs($admin)->delete(route('admin.manufacturers.milestones.destroy', ['porsche', $milestone]));

        $this->assertSame(
            [['created', 'Porsche — 1953 550 Spyder'], ['updated', 'Porsche — 1954 550 Spyder'], ['deleted', 'Porsche — 1954 550 Spyder']],
            AdminActivity::orderBy('id')->get()->map(fn ($entry) => [$entry->action, $entry->subject_label])->all(),
        );
        $this->assertSame(['milestone'], AdminActivity::distinct()->pluck('subject_type')->all());
    }
}

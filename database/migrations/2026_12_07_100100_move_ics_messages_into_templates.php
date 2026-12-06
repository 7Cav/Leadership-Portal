<?php

use App\Rollcall\IcsMessage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ICS message becomes a template like the roll call's (06DEC26): kept in `templates` and `template_versions` in
     * three kinds (new trooper, re-enlistment, incoming transfer), with a regiment default of each, a company's own and a
     * section's own, edited under Settings > Templates > ICS.
     *
     * Each kind gets its regiment default from the portal's starting text. A message saved on the old ICS page carries
     * over as the new-trooper kind: a company's becomes the company's own template and its default, a section's becomes
     * the section's own and its pick, and one saved on the regiment becomes the default's next version. A template
     * belongs to a company or a section, so a message saved on a platoon becomes a template of each of its sections that
     * had none nearer (picked for it), and one saved on a battalion a template of each company under it that had none.
     * The nearest unit's message is read first, as the old page did, so nothing a section rendered changes.
     * `ics_templates` is dropped after.
     */
    public function up(): void
    {
        $now = now();

        foreach (['ics_new_trooper' => IcsMessage::STARTER, 'ics_reenlistment' => IcsMessage::REENLISTMENT_STARTER, 'ics_transfer' => IcsMessage::TRANSFER_STARTER] as $type => $body) {
            if (! DB::table('templates')->whereNull('company_id')->whereNull('section_id')->where('artifact_type', $type)->exists()) {
                $this->newTemplate(null, null, $type, 'Regiment default', $body, null, $now);
            }
        }

        if (! Schema::hasTable('ics_templates')) {
            return;
        }

        $saved = DB::table('ics_templates')->join('units', 'units.id', '=', 'ics_templates.unit_id')
            // The deepest first: a section's own, then its platoon's, its company's, its battalion's, the regiment's.
            ->orderByDesc('units.path')
            ->get(['ics_templates.unit_id', 'ics_templates.body', 'ics_templates.updated_by', 'ics_templates.updated_at', 'units.type', 'units.path', 'units.parent_id']);

        foreach ($saved as $row) {
            match ($row->type) {
                'section' => $this->sectionTemplate($row),
                'company' => $this->companyTemplate($row->unit_id, $row),
                'platoon' => $this->sectionsUnder($row),
                default => $row->parent_id === null ? $this->regimentVersion($row) : $this->companiesUnder($row),
            };
        }

        Schema::dropIfExists('ics_templates');
    }

    public function down(): void
    {
        Schema::create('ics_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained('units')->cascadeOnDelete();
            $table->text('body');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Templates are never deleted (AD-17): the ICS kinds stay in `templates`, unused, after a rollback.
    }

    private function sectionTemplate(object $row, ?int $sectionId = null, string $name = 'Section ICS'): void
    {
        $sectionId ??= $row->unit_id;
        $id = $this->newTemplate(null, $sectionId, 'ics_new_trooper', $name, $row->body, $row->updated_by, $row->updated_at);

        if ($row->updated_by !== null) {
            $this->choose($sectionId, $id, $row->updated_by, $row->updated_at);
        }
    }

    /** A platoon's message, to each section under it that has none nearer. */
    private function sectionsUnder(object $row): void
    {
        $sections = DB::table('units')->where('type', 'section')->where('path', 'like', $row->path.'%')->pluck('id');

        foreach ($sections as $sectionId) {
            if (! DB::table('templates')->where('section_id', $sectionId)->where('artifact_type', 'ics_new_trooper')->exists()) {
                $this->sectionTemplate($row, $sectionId, 'Platoon ICS');
            }
        }
    }

    private function companyTemplate(int $companyId, object $row): void
    {
        if (DB::table('templates')->where('company_id', $companyId)->where('artifact_type', 'ics_new_trooper')->exists()) {
            return;
        }

        $id = $this->newTemplate($companyId, null, 'ics_new_trooper', 'Company ICS', $row->body, $row->updated_by, $row->updated_at);

        if ($row->updated_by !== null) {
            $this->choose($companyId, $id, $row->updated_by, $row->updated_at);
        }
    }

    /** A battalion's message, to each company under it with none of its own. */
    private function companiesUnder(object $row): void
    {
        $companies = DB::table('units')->where('type', 'company')->where('path', 'like', $row->path.'%')->pluck('id');

        foreach ($companies as $companyId) {
            $this->companyTemplate($companyId, $row);
        }
    }

    private function regimentVersion(object $row): void
    {
        $template = DB::table('templates')->whereNull('company_id')->whereNull('section_id')->where('artifact_type', 'ics_new_trooper')->first();
        $next = 1 + (int) DB::table('template_versions')->where('template_id', $template->id)->max('version');
        $versionId = DB::table('template_versions')->insertGetId([
            'template_id' => $template->id, 'company_id' => null, 'section_id' => null, 'artifact_type' => 'ics_new_trooper',
            'version' => $next, 'body' => $row->body, 'created_by' => $row->updated_by, 'created_at' => $row->updated_at,
        ]);
        DB::table('templates')->where('id', $template->id)->update(['active_version_id' => $versionId, 'updated_at' => $row->updated_at]);
    }

    private function newTemplate(?int $companyId, ?int $sectionId, string $type, string $name, string $body, ?int $by, mixed $at): int
    {
        $id = DB::table('templates')->insertGetId([
            'company_id' => $companyId, 'section_id' => $sectionId, 'artifact_type' => $type, 'name' => $name,
            'enabled' => true, 'created_by' => $by, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $versionId = DB::table('template_versions')->insertGetId([
            'template_id' => $id, 'company_id' => $companyId, 'section_id' => $sectionId, 'artifact_type' => $type,
            'version' => 1, 'body' => $body, 'created_by' => $by, 'created_at' => $at,
        ]);
        DB::table('templates')->where('id', $id)->update(['active_version_id' => $versionId]);

        return $id;
    }

    private function choose(int $unitId, int $templateId, int $by, mixed $at): void
    {
        DB::table('unit_template_choices')->insert([
            'unit_id' => $unitId, 'artifact_type' => 'ics_new_trooper', 'template_id' => $templateId,
            'chosen_by' => $by, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }
};

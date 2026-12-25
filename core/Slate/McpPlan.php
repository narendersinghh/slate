<?php
declare(strict_types=1);

namespace Slate;

/**
 * Planning tools of the MCP server: plan a site before building it, keep the agreed plan for later sessions, and audit
 * the design system for inconsistencies (SitePlan.php does the work).
 *
 * - plan_site (read): what is defined and what is missing, step by step, the stored plan, design-system issues, and a
 *   plan template (palette roles, type scale from a base size and ratio, spacing, radius/shadows, container/breakpoints,
 *   recommended global classes with ready-made CSS, content model, templates, components, pages).
 * - save_site_plan (write): store or update the agreed plan (sections merge; steps track progress).
 * - audit_design_system (read): colours without roles, missing type keys, broken scale, low contrast, duplicate and
 *   near-duplicate classes, hard-coded colours/fonts in classes, pages and templates, page CSS that should be global.
 */
final class McpPlan
{
    public static function tools(): array
    {
        $ro = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $rw = ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
        $cap = ['manage_menus', 'manage_settings'];
        $section = ['type' => ['string', 'object', 'array', 'null']];
        return [
            'plan_site' => ['group' => 'Planning', 'title' => 'Plan the site (start here)', 'annotations' => $ro, 'cap' => $cap,
                'handler' => [self::class, 'toolPlanSite'],
                'description' => 'Call before building or redesigning. Returns the build order (plan › design system › content model › templates and reusable parts › pages › launch), '
                    . 'a checklist of what the site already has and what is missing for each step, the plan stored by earlier sessions (if any), design-system issues, '
                    . 'and a plan template to fill in: colour palette with roles, type scale (h1-h6, body, small, button) from a base size and ratio with responsive notes, '
                    . 'spacing and section rhythm, radius and shadows, container and breakpoints, recommended global classes (buttons, eyebrow, lead, cards, icon boxes, grids, '
                    . 'section variants, stats) with ready-made CSS, content model, templates, components and pages. Agree the plan with the user, then save it with save_site_plan.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'brief' => ['type' => 'string', 'maxLength' => 4000, 'description' => 'What the site is about (optional; echoed back so the plan can start from it).'],
                    'base_size' => ['type' => 'number', 'minimum' => 12, 'maximum' => 24, 'description' => 'Body text size in px for the suggested type scale (default: the current body size).'],
                    'ratio' => ['type' => 'number', 'minimum' => 1.05, 'maximum' => 1.8, 'description' => 'Scale ratio between heading levels, e.g. 1.2, 1.25 (default), 1.333.'],
                ]]],
            'save_site_plan' => ['group' => 'Planning', 'title' => 'Save the site plan', 'annotations' => $rw, 'write' => true, 'cap' => $cap,
                'handler' => [self::class, 'toolSaveSitePlan'],
                'description' => 'Store the plan agreed with the user so later sessions continue from it (plan_site returns it as stored_plan). Sections sent replace the stored ones, '
                    . 'others stay (replace:true replaces the whole plan; a section set to null is removed). Sections: ' . implode(', ', array_keys(SitePlan::SECTIONS)) . '. '
                    . 'steps tracks progress with exactly these step names: ' . implode(', ', array_keys(SitePlan::STEPS)) . ', each set to ' . implode(', ', SitePlan::STEP_STATES)
                    . ', e.g. {"design_system": "done", "pages": "doing"}. Keep it to decisions and lists, not page copy. '
                    . 'Saving the plan does not change the site: apply it with update_design_system, save_post_type, save_template, write_page …',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['plan'], 'properties' => [
                    'plan' => ['type' => 'object', 'additionalProperties' => false, 'description' => 'Plan sections (see plan_site plan_template).',
                        'properties' => ['steps' => ['type' => ['object', 'null'], 'additionalProperties' => false, 'description' => 'Progress per step (only these names).',
                            'properties' => array_map(static fn($d) => ['type' => 'string', 'enum' => SitePlan::STEP_STATES, 'description' => $d], SitePlan::STEPS)]]
                            + array_map(static fn($d) => $section + ['description' => $d], SitePlan::SECTIONS)],
                    'replace' => ['type' => 'boolean', 'description' => 'Replace the whole stored plan instead of merging sections (with an empty plan {} the stored plan is deleted). Default false.'],
                ]]],
            'audit_design_system' => ['group' => 'Design system', 'title' => 'Check the design system', 'annotations' => $ro, 'cap' => $cap,
                'handler' => [self::class, 'toolAuditDesignSystem'],
                'description' => 'Find inconsistencies (read-only): colours without roles or with low contrast, duplicate colours, missing or unordered type sizes, '
                    . 'missing common classes, duplicate and near-duplicate classes, hard-coded colours, fonts and px font sizes in classes, a .container that ignores the '
                    . 'Content width setting, and designed pages/templates with hard-coded colours or fonts instead of var(--…) or one-off CSS repeated across pages. '
                    . 'Each issue has a severity (error, warning, suggestion) and a fix. Run it after changing the design system and after building pages.',
                'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
                    'include_pages' => ['type' => 'boolean', 'description' => 'Also check designed pages and templates (default true).'],
                ]]],
        ];
    }

    public static function toolPlanSite(array $a): array
    {
        $out = SitePlan::skeleton((float)($a['base_size'] ?? 0), (float)($a['ratio'] ?? 0));
        if (trim((string)($a['brief'] ?? '')) !== '') {
            $out['brief'] = trim((string)$a['brief']);
        }
        $tools = array_keys(Mcp::allTools());
        $out['optional_tools'] = array_values(array_intersect(['list_components', 'save_component', 'list_popups', 'save_popup'], $tools));
        return $out;
    }

    public static function toolSaveSitePlan(array $a): array
    {
        try {
            [$plan, $warnings] = SitePlan::save((array)$a['plan'], !empty($a['replace']), (string)(Auth::user()['display_name'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            throw new ToolError($e->getMessage());
        }
        log_activity('mcp_site_plan_saved', implode(', ', array_keys((array)$a['plan'])));
        return ['saved' => $plan !== null, 'plan' => $plan ?? new \stdClass()] + ($plan === null ? ['deleted' => true] : []) + ($warnings ? ['warnings' => $warnings] : []);
    }

    public static function toolAuditDesignSystem(array $a): array
    {
        return SitePlan::audit($a['include_pages'] ?? true, [Mcp::class, 'canRead']);
    }
}

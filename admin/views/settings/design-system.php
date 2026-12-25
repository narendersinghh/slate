<?php
/** Styles editor (Appearance › Styles): colours, variables, typography, classes and layout, edited in admin/assets/design-system.js. */
use Slate\DesignSystem;
use Slate\SitePlan;

$ds = DesignSystem::get();
$dsJson = (string)json_encode($ds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<?php if ($u = DesignSystem::fontsUrl($ds)): ?><link rel="stylesheet" href="<?= e($u) ?>"><?php endif; ?>
<?php if ($fc = \Slate\Fonts::faceCss()): ?><style id="slate-fonts-preview"><?= $fc ?></style><?php endif; ?>
<input type="hidden" name="ds_json" data-ds-json>
<?php /* What the editor loaded: the save merges only what changed here (DesignSystem::merge), never stale values. */ ?>
<input type="hidden" name="ds_base" value="<?= e($dsJson) ?>">
<script type="application/json" data-ds-config><?= json_encode([
    'ds' => $ds,
    'fonts' => DesignSystem::FONTS,
    'systemFonts' => DesignSystem::SYSTEM_FONTS,
    'ownFonts' => array_map(static fn($f) => \Slate\Fonts::stack($f['name']), \Slate\Fonts::all()) ?: new \stdClass(),
    'singleWeightFonts' => DesignSystem::SINGLE_WEIGHT_FONTS,
    'typeKeys' => DesignSystem::TYPE_KEYS,
    'colorRoles' => DesignSystem::COLOR_ROLES,
    'classGroups' => DesignSystem::CLASS_GROUPS,
    'varKinds' => DesignSystem::VAR_KINDS,
    'recommended' => SitePlan::RECOMMENDED_CLASSES,
    'starterClasses' => SitePlan::STARTER_CLASSES,
    'containerCss' => DesignSystem::CONTAINER_CSS,
    'builtinClasses' => array_column(DesignSystem::defaults()['classes'], 'css', 'name'),
    'audit' => SitePlan::audit(false),
], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<div class="dse" data-ds-editor>
  <noscript><p class="muted">The styles editor needs JavaScript.</p></noscript>
</div>

<?php
/** Components: reusable sections and loop item cards, with where each one is used. */
use Slate\AdminUi;
use Slate\Components;

echo AdminUi::header('Components', 'Sections and cards designed once and placed on many pages. Change a design here and every page follows; each page keeps its own texts, links and images.', 'layers',
    ['New component' => [admin_url('components/new'), 'primary', 'plus']]);
if (!$components):
    echo AdminUi::emptyState('No components yet', 'Make one for anything that repeats across pages: a call to action band, a stats row, a testimonial or team card.', 'layers',
        ['New component' => admin_url('components/new')]);
else:
    $rows = [];
    foreach ($components as $c) {
        $rows[] = [$c, Components::usage((string)$c['name'])];
    }
    echo AdminUi::kpis(['Components' => (string)count($components), 'Sections' => (string)count(array_filter($components, static fn($c) => $c['kind'] === 'section')),
        'Loop items' => (string)count(array_filter($components, static fn($c) => $c['kind'] === 'item'))]);
?>
<div class="card">
  <div class="table-wrap"><table class="table" data-components>
    <thead><tr><th>Component</th><th>Kind</th><th>Slots</th><th>Used on</th><th>Changed</th></tr></thead>
    <tbody>
    <?php foreach ($rows as [$c, $u]): ?>
      <tr data-component-row="<?= e($c['name']) ?>">
        <td><a class="row-title" href="<?= e(admin_url('components/' . $c['name'])) ?>"><?= e($c['label']) ?></a><br><code class="muted small"><?= e($c['name']) ?></code></td>
        <td><?= AdminUi::pill(Components::KINDS[$c['kind']] ?? $c['kind'], $c['kind'] === 'item' ? 'info' : '') ?></td>
        <td class="small"><?= e(implode(', ', array_keys((array)$c['slots'])) ?: '-') ?></td>
        <td class="small"><?= count($u['pages']) ?> page<?= count($u['pages']) === 1 ? '' : 's' ?><?= $u['templates'] ? ', ' . count($u['templates']) . ' template' . (count($u['templates']) === 1 ? '' : 's') : '' ?></td>
        <td class="small muted nowrap"><?= !empty($c['updated_at']) ? e(time_ago($c['updated_at'])) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
<p class="muted small">Place a component in a designed page with <code>&lt;div data-component="name"&gt;</code> and its <code>data-slot</code> parts, or in a template with <code>{{component:name}}</code>. A loop item component is the card of a repeating group: choose it in the group's panel on the page.</p>

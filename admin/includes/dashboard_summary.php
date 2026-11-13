<?php foreach (array_unique(array_column($modules, 'grupo')) as $groupIndex=>$group): ?>
<section class="dashboard-section dashboard-overview" aria-labelledby="dashboard-group-<?= (int)$groupIndex ?>">
    <div class="section-heading"><h2 id="dashboard-group-<?= (int)$groupIndex ?>"><?= admin_escapar($group) ?></h2></div>
    <div class="dashboard-groups">
        <?php foreach ($modules as $key=>$module): if ($module['grupo'] !== $group) continue; ?>
        <section class="dashboard-group" aria-labelledby="dashboard-<?= admin_escapar($key) ?>-title">
            <h3 id="dashboard-<?= admin_escapar($key) ?>-title"><a href="<?= admin_escapar($module['url']) ?>"><?= admin_escapar($module['titulo']) ?></a></h3>
            <?php if (isset($module['descripcion'])): ?><p class="project-form-note"><?= admin_escapar($module['descripcion']) ?></p><?php endif; ?>
            <?php if (($statistics[$key] ?? null) === null): ?>
                <p class="admin-alert admin-alert-error" role="status">No disponible</p>
            <?php else: ?>
                <dl class="dashboard-metrics">
                    <?php foreach ($statistics[$key] as $label=>$value): ?>
                    <div class="dashboard-metric<?= $label === 'Visibles' ? ' dashboard-metric-visible' : ($label === 'Ocultos' ? ' dashboard-metric-hidden' : '') ?>">
                        <dt><?= admin_escapar($label) ?></dt><dd><?= (int)$value ?></dd>
                    </div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>
        </section>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>

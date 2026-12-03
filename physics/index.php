<?php
declare(strict_types=1);
$site_page_title = 'Физика — xelopat';
$site_page_description = 'Учебный дневник: классическая механика, математика и квантовая физика.';
$site_page_noindex = true;
include $_SERVER['DOCUMENT_ROOT'] . '/header.php';
$physics = json_decode((string)file_get_contents(__DIR__ . '/progress.json'), true);
$labels = ['understood'=>'Понимание подтверждено','gray'=>'Вернуться','planned'=>'Не проверено'];
$nodes = [];
foreach ($physics['topics'] as $topic) $nodes[$topic['id']] = $topic;
$counts = array_count_values(array_column($physics['topics'], 'status'));
?>
<link rel="stylesheet" href="/physics/physics.css?v=<?= filemtime(__DIR__ . '/physics.css') ?>">
<main class="page physics"><div class="page-wrap">
  <header class="ph-head"><p class="ph-kicker">Хобби / Учебный дневник</p><h1 class="page-title" data-type="off">Физика</h1><p><?= site_h($physics['goal']) ?></p><small>Обновлено: <?= site_h($physics['updated']) ?></small></header>
  <nav class="ph-nav" aria-label="Разделы физики"><a href="#next">Продолжить</a><a href="#map">Карта знаний</a><a href="#journal">Журнал</a><a href="#illustrations">Иллюстрации</a></nav>
  <section id="next" class="ph-panel"><p class="ph-kicker">Следующая точка</p><h2><?= site_h($nodes[$physics['next']['topic']]['title']) ?></h2><p><?= site_h($physics['next']['question']) ?></p></section>
  <section id="map"><h2>Карта знаний</h2><p class="ph-muted">Статус отражает наблюдаемое понимание, а не процент освоения курса.</p>
  <div class="ph-legend"><?php foreach ($labels as $key=>$label): ?><span class="ph-state <?= site_h($key) ?>"><?= site_h($label) ?> · <?= (int)($counts[$key] ?? 0) ?></span><?php endforeach; ?></div>
  <div class="ph-graph"><?php foreach ($physics['topics'] as $t): ?><article id="<?= site_h($t['id']) ?>" class="ph-node <?= site_h($t['status']) ?>"><span class="ph-state <?= site_h($t['status']) ?>"><?= site_h($labels[$t['status']]) ?></span><h3><?= site_h($t['title']) ?></h3><?php if ($t['note']): ?><p><?= site_h($t['note']) ?></p><?php endif; ?><?php if ($t['requires']): ?><div class="ph-deps">Предпосылки: <?php foreach ($t['requires'] as $d): ?><a href="#<?= site_h($d) ?>"><?= site_h($nodes[$d]['title']) ?></a><?php endforeach; ?></div><?php endif; ?></article><?php endforeach; ?></div></section>
  <section id="journal"><h2>История занятий</h2><?php foreach (array_reverse($physics['sessions']) as $s): ?><details class="ph-panel ph-session" open><summary><?= site_h($s['title']) ?> <small><?= site_h($s['date']) ?></small></summary><?php foreach ($s['entries'] as $e): ?><div class="ph-entry"><h3><a href="#<?= site_h($e['topic']) ?>"><?= site_h($e['question']) ?></a></h3><p><?= site_h($e['result']) ?></p></div><?php endforeach; ?></details><?php endforeach; ?></section>
  <section id="illustrations"><h2>Иллюстрации и эксперименты</h2><p class="ph-muted">Учебные схемы сохранены в HTML. <a href="/physics/illustrations.html">Открыть отдельно</a>.</p><?php include __DIR__ . '/illustrations.html'; ?></section>
</div></main>
</body></html>

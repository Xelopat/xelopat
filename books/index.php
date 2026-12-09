<?php
declare(strict_types=1);
require_once $_SERVER['DOCUMENT_ROOT'] . '/auth/lib.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/books_lib.php';
$user = auth_current_user();
$editor = user_has_role($user, 'editor');
header('Cache-Control: private, no-store');

function books_out(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
try {
    if (isset($_GET['cover'])) {
        foreach (books_load() as $book) {
            if ($book['id'] !== (string)$_GET['cover'] || !books_access($book, $user)) continue;
            $path = books_cover_path($book['cover']);
            if (!$path || !is_file($path)) break;
            header('Content-Type: image/' . (pathinfo($path, PATHINFO_EXTENSION) === 'jpg' ? 'jpeg' : pathinfo($path, PATHINFO_EXTENSION)));
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;
        }
        http_response_code(404);
        exit;
    }
    if (isset($_GET['api'])) {
        if ($_GET['api'] === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            $items = array_values(array_filter(books_load(), fn($b) => books_access($b, $user)));
            books_out(200, ['items' => array_map(fn($b) => books_public($b, $editor), $items)]);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') books_out(405, ['error' => 'Только POST.']);
        if (!$editor) books_out(403, ['error' => 'Войди как редактор.']);
        if (!csrf_check((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) books_out(403, ['error' => 'Сессия устарела. Войди снова; черновик останется в этом браузере.']);
        $raw = file_get_contents('php://input', false, null, 0, 3 * 1024 * 1024 + 1);
        if (strlen($raw) > 3 * 1024 * 1024) books_out(413, ['error' => 'Обложка слишком большая.']);
        $input = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($input)) books_out(400, ['error' => 'Не удалось прочитать запись.']);
        if ($_GET['api'] === 'save') books_out(200, ['item' => books_public(books_save($input, $user), true)]);
        if ($_GET['api'] === 'delete') {
            books_mutate(function (array &$items) use ($input, $user) {
                foreach ($items as $i => $book) {
                    if ($book['id'] !== ($input['id'] ?? '') || !books_access($book, $user)) continue;
                    if ($book['revision'] !== (int)($input['revision'] ?? -1)) throw new RuntimeException('Книга изменилась. Обнови страницу перед удалением.', 409);
                    array_splice($items, $i, 1);
                    return;
                }
                throw new RuntimeException('Книга не найдена.', 404);
            });
            books_out(200, ['ok' => true]);
        }
        books_out(400, ['error' => 'Неизвестное действие.']);
    }
    $items = array_values(array_filter(books_load(), fn($b) => books_access($b, $user)));
} catch (Throwable $e) {
    $code = $e instanceof InvalidArgumentException || $e instanceof JsonException ? 400 : (in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 500);
    if (isset($_GET['api'])) books_out($code, ['error' => $code === 500 ? 'Не удалось сохранить данные на сервере. Попробуй ещё раз.' : $e->getMessage()]);
    http_response_code(503);
    exit('Библиотека временно недоступна. Попробуй обновить страницу позже.');
}
$publicItems = array_map(fn($book) => books_public($book, $editor), $items);
$published = array_values(array_filter($publicItems, fn($book) => !$book['draft']));
$initial = books_page_list($published, $_SERVER['QUERY_STRING'] ?? '');
$site_page_title = 'Книги — xelopat';
include $_SERVER['DOCUMENT_ROOT'] . '/header.php';
?>
<link rel="stylesheet" href="/books/books.css?v=<?= filemtime(__DIR__ . '/books.css') ?>">
<main class="page books"><div class="page-wrap">
  <div class="bk-heading"><h1 class="page-title" data-type="off">Книги</h1>
    <div class="bk-actions">
      <a class="bk-reader-link" href="https://pochitay.xelopat.ru/">pochitay · читалка для Android</a>
      <?php if ($editor): ?><button type="button" id="bkDrafts">Черновики <span id="bkDraftCount">0</span></button><button type="button" id="bkAdd" class="bk-primary">+ Добавить книгу</button><?php endif; ?>
    </div>
  </div>
  <div id="bkRecovery" class="bk-notice" hidden></div>
  <div class="bk-results"><div class="bk-active-filters"><div id="bkApplied" class="bk-chips" aria-label="Активные фильтры"></div><button type="button" id="bkReset" hidden>Сбросить</button></div><span id="bkCount" role="status"></span></div>
  <div class="bk-layout">
    <aside class="bk-panel bk-sidebar" aria-label="Фильтры книг">
      <label class="bk-search" for="bkSearch">Поиск</label><input id="bkSearch" type="search" placeholder="Название или автор" autocomplete="off">
      <section class="bk-filter-group" aria-labelledby="bkStatusLabel"><h2 id="bkStatusLabel">Статус чтения</h2><div id="bkStatuses" class="bk-chips"></div></section>
      <section class="bk-filter-group" aria-labelledby="bkGenreLabel"><h2 id="bkGenreLabel">Жанры</h2><div id="bkGenres" class="bk-chips"></div></section>
      <section class="bk-filter-group" aria-labelledby="bkTagLabel"><h2 id="bkTagLabel">Личные метки</h2><p class="bk-filter-hint">Свои подборки: «Любимое», «Перечитать», «По работе».</p><div id="bkTags" class="bk-chips"></div></section>
    </aside>
    <section class="bk-panel bk-list-panel" aria-labelledby="bkListLabel">
      <h2 id="bkListLabel">Список</h2>
      <div class="bk-sort"><span id="bkSortLabel">Порядок</span><div id="bkSort" role="group" aria-labelledby="bkSortLabel"><button type="button" data-sort="read" aria-pressed="true">Прочитанные сначала</button><button type="button" data-sort="added" aria-pressed="false">Недавно добавленные</button><button type="button" data-sort="title" aria-pressed="false">По названию</button><button type="button" data-sort="author" aria-pressed="false">По автору</button></div></div>
      <div id="bkGrid" class="bk-grid">
        <?php foreach ($initial as $book): ?>
          <button type="button" class="bk-card" data-book="<?= h($book['id']) ?>">
            <div class="bk-cover">
              <?php if ($book['coverUrl'] !== ''): ?>
                <img src="<?= h($book['coverUrl']) ?>" alt="" loading="lazy">
              <?php else: ?>
                <div class="bk-cover-placeholder"><?= h($book['title'] ?: 'Книга') ?></div>
              <?php endif; ?>
            </div>
            <div class="bk-card-body">
              <h3><?= h($book['title']) ?></h3>
              <div class="bk-author"><?= h($book['description']) ?></div>
              <div class="bk-chips bk-card-meta">
                <span class="bk-badge" data-status="<?= h($book['status']) ?>"><?= h(BOOK_STATUSES[$book['status']]) ?></span>
                <?php if ($book['seriesRead'] !== null): ?><span class="bk-badge">В серии прочитано: <?= h((string)$book['seriesRead']) ?></span><?php endif; ?>
                <?php foreach ($book['genres'] as $genre): ?><span class="bk-badge"><?= h($genre) ?></span><?php endforeach; ?>
                <?php foreach ($book['tags'] as $tag): ?><span class="bk-badge bk-personal-tag"><?= h($tag) ?></span><?php endforeach; ?>
              </div>
              <?php if ($book['details'] !== ''): ?><p class="bk-note"><?= h($book['details']) ?></p><?php endif; ?>
              <?php if ($book['status'] === 'read' && $book['finished'] !== ''): ?>
                <div class="bk-card-date"><?= h(books_finished_text($book['finished'])) ?></div>
              <?php endif; ?>
            </div>
          </button>
        <?php endforeach; ?>
      </div>
      <div id="bkEmpty" class="bk-empty" <?= $initial ? 'hidden' : '' ?>>
        <strong><?= $published ? 'Ничего не нашлось' : 'Книги пока не добавлены' ?></strong>
      </div>
      <button type="button" id="bkMore" class="bk-more" hidden>Показать ещё</button>
    </section>
  </div>
  <noscript>Для поиска и редактирования книг включи JavaScript.</noscript>
</div></main>
<dialog id="bkView" class="bk-dialog"><div class="bk-dialog-head"><span>Книга</span><button type="button" data-close="bkView" aria-label="Закрыть книгу">×</button></div><div id="bkViewContent" class="bk-view-content"></div><?php if ($editor): ?><div class="bk-dialog-foot"><button type="button" id="bkEdit" class="bk-primary">Изменить</button></div><?php endif; ?></dialog>
<?php if ($editor): ?>
<dialog id="bkDraftDialog" class="bk-dialog"><div class="bk-dialog-head"><h2>Черновики</h2><button type="button" data-close="bkDraftDialog" aria-label="Закрыть черновики">×</button></div><p class="bk-hint">Видны только тебе. Продолжай с любого устройства после сохранения на сервере.</p><div id="bkDraftList"></div></dialog>
<dialog id="bkEditor" class="bk-dialog bk-editor"><form id="bkForm">
  <div class="bk-dialog-head"><h2 id="bkEditorTitle">Новая книга</h2><button type="button" id="bkCloseEditor" aria-label="Закрыть редактор">×</button></div>
  <p id="bkDraftHint" class="bk-hint">Это черновик. Добавь книгу в библиотеку, когда будешь готов.</p>
  <div class="bk-editor-top"><div class="bk-cover-control"><button type="button" id="bkPickCover" class="bk-cover-pick" aria-label="Выбрать обложку"><img id="bkCoverPreview" alt="Обложка" hidden><span id="bkCoverLabel">+ Обложка</span></button><input type="file" id="bkCoverFile" accept="image/jpeg,image/png,image/webp" hidden><button type="button" id="bkRemoveCover" class="bk-text-button" hidden>Убрать обложку</button><span class="bk-hint">Можно перетащить или вставить картинку</span></div>
  <div class="bk-fields"><label>Название <input name="title" maxlength="300" placeholder="Например, Дюна" autocomplete="off"></label><label>Автор <input name="description" maxlength="300" placeholder="Фрэнк Герберт" list="bkAuthors" autocomplete="off"></label><datalist id="bkAuthors"></datalist><label>Статус <select name="status"><?php foreach (BOOK_STATUSES as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label></div></div>
  <div class="bk-fields bk-series"><label>Прочитано книг в серии <input name="seriesRead" inputmode="numeric" pattern="[0-9]+" placeholder="Не указано"></label></div>
  <div id="bkDateLabel" class="bk-date" hidden><span>Дата завершения</span><input name="finished" type="hidden"><div class="bk-date-parts"><label>День<input name="finishedDay" type="number" inputmode="numeric" min="1" max="31" placeholder="3"></label><label>Месяц<select name="finishedMonth"><option value="">Не указан</option><option value="1">Январь</option><option value="2">Февраль</option><option value="3">Март</option><option value="4">Апрель</option><option value="5">Май</option><option value="6">Июнь</option><option value="7">Июль</option><option value="8">Август</option><option value="9">Сентябрь</option><option value="10">Октябрь</option><option value="11">Ноябрь</option><option value="12">Декабрь</option></select></label><label>Год<input name="finishedYear" type="number" inputmode="numeric" min="1" max="9999" placeholder="Не указан"></label></div><p class="bk-hint">Укажи только то, что хочешь показать. Можно оставить один день, например 3.</p><div class="bk-actions"><button type="button" id="bkDateToday">Сегодня</button><button type="button" id="bkDateClear">Убрать дату</button></div></div>
  <div class="bk-fields"><div class="bk-tag-field" data-field="genres"><label for="bkGenreInput">Жанры</label><div class="bk-chips bk-edit-chips"></div><div class="bk-tag-entry"><input id="bkGenreInput" placeholder="Найти или добавить жанр" maxlength="40" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="bkGenreSuggestions"><button type="button" class="bk-tag-add">Добавить</button></div><div id="bkGenreSuggestions" class="bk-suggestions" role="listbox" hidden></div></div>
  <div id="bkExtra" class="bk-fields"><label>Описание <textarea name="details" rows="4" maxlength="30000" placeholder="Что запомнилось, кому посоветовал бы…"></textarea></label><div class="bk-tag-field" data-field="tags"><label for="bkTagInput">Личные метки</label><p class="bk-filter-hint">Например, «Любимое», «Перечитать» или «По работе».</p><div class="bk-chips bk-edit-chips"></div><div class="bk-tag-entry"><input id="bkTagInput" placeholder="Найти или добавить метку" maxlength="40" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="bkTagSuggestions"><button type="button" class="bk-tag-add">Добавить</button></div><div id="bkTagSuggestions" class="bk-suggestions" role="listbox" hidden></div></div></div></div>
  <div id="bkSaveStatus" class="bk-save-status" role="status" aria-live="polite"></div><div class="bk-actions"><button type="button" id="bkRetry" hidden>Повторить сохранение</button><button type="button" id="bkCopy" hidden>Сохранить отдельным черновиком</button></div>
  <div class="bk-dialog-foot"><button type="button" id="bkDelete" class="bk-danger">Удалить черновик</button><div class="bk-actions"><button type="button" id="bkDone">Закрыть</button><button type="submit" id="bkPublish" class="bk-primary">Добавить в библиотеку</button></div></div>
</form></dialog>
<?php endif; ?>
<script id="bkData" type="application/json"><?= json_encode(['items' => $publicItems, 'editor' => $editor, 'user' => $editor ? (string)$user['id'] : '', 'csrf' => $editor ? csrf_token() : '', 'statuses' => BOOK_STATUSES], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="/books/books.js?v=<?= filemtime(__DIR__ . '/books.js') ?>" defer></script>

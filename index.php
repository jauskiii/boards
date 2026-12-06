<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if (!is_installed()) { header('Location: install.php'); exit; }
start_session();
if (!current_user()) { header('Location: login.php'); exit; }
$name = app_config()['app']['name'] ?? 'Boards';
$v = h(APP_VERSION);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf" content="<?= h($_SESSION['csrf']) ?>">
<title><?= h($name) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/app.css?v=<?= $v ?>">
</head>
<body>
<div class="app" id="app">
<aside class="side" id="side">
  <div class="brand"><i></i><?= h($name) ?></div>
  <div id="folders"></div>
  <button class="add" id="newFolder">+ New folder</button>
  <button class="add" id="fromTpl">+ New from build template</button>
  <div class="foot"><span id="ver">v<?= $v ?></span></div>
</aside>
<header class="top">
  <button class="btn menu-t" id="menuT" aria-label="Boards">☰</button>
  <h1 id="bTitle">Loading…</h1>
  <button class="btn ghost" id="boardMenu" title="Board options" aria-label="Board options">⋯</button>
  <div class="seg" id="viewSeg"><button data-v="board">Board</button><button data-v="read">Reading view</button></div>
  <div class="avs" id="avs"></div>
  <button class="btn pri" id="shareB">Share</button>
  <button class="me btn" id="meB" title="Account"></button>
</header>
<main class="stage" id="stage">
  <div class="tools" id="tools">
    <button data-add="note" title="Note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 9h8M8 13h8M8 17h5"/></svg>Note</button>
    <button data-add="list" title="List"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1.3"/><circle cx="4.5" cy="12" r="1.3"/><circle cx="4.5" cy="18" r="1.3"/></svg>List</button>
    <button data-add="table" title="Table"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M3 15h18M10 4v16"/></svg>Table</button>
    <button data-add="link" title="Link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/></svg>Link</button>
    <button id="arrange" title="Tidy up cards"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>Tidy</button>
  </div>
  <div class="vp" id="vp"><div class="surf" id="surf"></div></div>
  <div class="readv" id="readv"><p class="mark">Reading view – cards in columns. Blue names open ESO-Hub.</p><div class="cols" id="cols"></div></div>
  <div class="zoom"><button id="zo" aria-label="Zoom out">−</button><span id="zl">100%</span><button id="zi" aria-label="Zoom in">+</button></div>
  <div class="toast" id="toast" role="status"></div>
</main>
</div>

<div class="dlg" id="dlg"><div class="box" id="box"></div></div>
<form id="logoutF" method="post" action="logout.php" hidden><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"></form>

<script src="assets/links.js?v=<?= $v ?>"></script>
<script src="assets/app.js?v=<?= $v ?>"></script>
</body>
</html>

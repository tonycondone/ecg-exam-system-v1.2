<?php

/**
 * Index demo: the "My questions" query, before and after the index.
 * Uses a throwaway in-memory database - your real data is never touched.
 *
 * Run from the backend folder:  php examples/index-demo.php
 */

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 1. A questions table shaped like the real one (only the columns we need).
$db->exec('CREATE TABLE questions (
    id          INTEGER PRIMARY KEY,
    created_by  INTEGER NOT NULL,
    status      TEXT    NOT NULL,
    updated_at  TEXT    NOT NULL
)');

// 2. Fill it with 50,000 questions from 40 authors.
$statuses = ['draft', 'pending', 'approved', 'rejected', 'archived'];
$insert = $db->prepare('INSERT INTO questions (created_by, status, updated_at) VALUES (?, ?, ?)');
$db->beginTransaction();
for ($i = 0; $i < 50000; $i++) {
    $insert->execute([
        random_int(1, 40),                                    // author
        $statuses[array_rand($statuses)],                     // status
        date('Y-m-d H:i:s', time() - random_int(0, 31536000)), // sometime this year
    ]);
}
$db->commit();

// 3. The question the app asks when author 7 opens "My questions" -> Pending.
//    (This is the SQL Laravel builds from QuestionController::index.)
$sql = "SELECT * FROM questions
        WHERE created_by = 7 AND status = 'pending'
        ORDER BY updated_at DESC, id DESC
        LIMIT 15";

function run(PDO $db, string $sql, string $label): void
{
    // How the database plans to answer it.
    $plan = implode(' ; ', array_column($db->query("EXPLAIN QUERY PLAN $sql")->fetchAll(PDO::FETCH_ASSOC), 'detail'));

    // How long it takes: run it 200 times, like 200 page loads.
    $start = hrtime(true);
    for ($i = 0; $i < 200; $i++) {
        $rows = $db->query($sql)->fetchAll();
    }
    $ms = (hrtime(true) - $start) / 1e6 / 200;

    printf("%s\n  plan: %s\n  time: %.3f ms per page load, %d rows returned\n\n", $label, $plan, $ms, count($rows));
}

run($db, $sql, 'BEFORE (no index on author)');

// 4. The index from our migration: author -> status -> date.
$db->exec('CREATE INDEX questions_author_status_updated_index
           ON questions (created_by, status, updated_at)');

run($db, $sql, 'AFTER (questions_author_status_updated_index)');

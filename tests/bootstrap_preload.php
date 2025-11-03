<?php
// Preload stub para evitar fatals quando phpunit carrega/parsa testes.
// Coloque este arquivo em tests/bootstrap_preload.php e adicione-o
// em "autoload.files" do composer (ou apenas mantenha o stub no topo do tests/bootstrap.php).
if (!class_exists('WP_UnitTestCase', false)) {
    class WP_UnitTestCase {}
}
<?php
/**
 * ACEDE — Pied de page commun : fermeture du layout et scripts JS (CDN)
 * $scriptsSupplementaires (string, optionnel) : scripts propres à la page.
 */
?>
        </main>

        <footer class="text-center py-3 small" style="color: var(--texte-secondaire);">
            &copy; <?= date('Y') ?> ACEDE — Gestion nationale des membres · République démocratique du Congo
        </footer>
    </div><!-- /.app-contenu -->
</div><!-- /.app-wrapper -->

<!-- Bibliothèques JavaScript (CDN) -->
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/fr.js"></script>

<!-- Application ACEDE -->
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
<script src="<?= e(asset_url('assets/js/hors-ligne.js')) ?>"></script>

<?php if (!empty($scriptsSupplementaires)) { echo $scriptsSupplementaires; } ?>
</body>
</html>

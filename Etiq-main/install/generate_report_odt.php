<?php
declare(strict_types=1);

/**
 * Génère Rapport_securite_Etiq.odt à la racine du projet.
 * Usage : php install/generate_report_odt.php
 */

$appRoot = dirname(__DIR__);
$output = $appRoot . '/Rapport_securite_Etiq.odt';
$today = date('d/m/Y');
$iso = date('Y-m-d');

$mimetype = 'application/vnd.oasis.opendocument.text';

$manifest = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0">
  <manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/>
  <manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>
  <manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/>
  <manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/>
</manifest:manifest>
XML;

$meta = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-meta xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:dc="http://purl.org/dc/elements/1.1/"
  xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0">
  <office:meta>
    <dc:title>Rapport de sécurité — Application Étiq</dc:title>
    <dc:creator>Audit sécurité Étiq</dc:creator>
    <dc:date>{$iso}</dc:date>
  </office:meta>
</office:document-meta>
XML;

$styles = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<office:document-styles xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"
  xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
  xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0">
  <office:styles>
    <style:style style:name="Standard" style:family="paragraph"/>
    <style:style style:name="Heading_20_1" style:family="paragraph" style:parent-style-name="Standard">
      <style:text-properties fo:font-size="18pt" fo:font-weight="bold"/>
    </style:style>
    <style:style style:name="Heading_20_2" style:family="paragraph" style:parent-style-name="Standard">
      <style:text-properties fo:font-size="14pt" fo:font-weight="bold"/>
    </style:style>
    <style:style style:name="Heading_20_3" style:family="paragraph" style:parent-style-name="Standard">
      <style:text-properties fo:font-size="12pt" fo:font-weight="bold"/>
    </style:style>
  </office:styles>
</office:document-styles>
XML;

function xmlEsc(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function p(string $text, string $style = 'Standard'): string
{
    return '<text:p text:style-name="' . $style . '">' . xmlEsc($text) . '</text:p>';
}

function h(string $text, int $level): string
{
    return '<text:h text:outline-level="' . $level . '" text:style-name="Heading_20_' . $level . '">'
        . xmlEsc($text) . '</text:h>';
}

/** @param list<string> $items */
function li(array $items): string
{
    $rows = '';
    foreach ($items as $item) {
        $rows .= '<text:list-item>' . p($item) . '</text:list-item>';
    }

    return '<text:list text:style-name="L1">' . $rows . '</text:list>';
}

/** @param list<string> $headers @param list<list<string>> $rows */
function table(array $headers, array $rows): string
{
    $head = '';
    foreach ($headers as $cell) {
        $head .= '<table:table-cell>' . p($cell) . '</table:table-cell>';
    }
    $body = '';
    foreach ($rows as $row) {
        $body .= '<table:table-row>';
        foreach ($row as $cell) {
            $body .= '<table:table-cell>' . p($cell) . '</table:table-cell>';
        }
        $body .= '</table:table-row>';
    }
    $n = count($headers);

    return '<table:table table:name="Table">'
        . '<table:table-column table:number-columns-repeated="' . $n . '"/>'
        . '<table:table-header-rows><table:table-row>' . $head . '</table:table-row></table:table-header-rows>'
        . $body
        . '</table:table>';
}

$parts = [];

$parts[] = h('Rapport de sécurité et de maintenance', 1);
$parts[] = p('Application : Étiq — Générateur d\'étiquettes');
$parts[] = p('Date du rapport : ' . $today);
$parts[] = p('Version API documentée : 2026-06-04-v4');
$parts[] = p('Périmètre : audit sécurité, corrections appliquées, état actuel et recommandations de déploiement.');

$parts[] = h('1. Contexte', 2);
$parts[] = p(
    'Étiq est une application PHP/JavaScript permettant d\'importer des fichiers CSV ou JSON, '
    . 'de gérer des modèles PDF par projet et d\'exporter des étiquettes. L\'application dispose '
    . 'd\'une interface utilisateur (index.html), d\'une interface d\'administration (admin.html) '
    . 'et d\'une API JSON centralisée (api.php). Les utilisateurs sont stockés dans une base MySQL '
    . 'dédiée ; les projets et fichiers dans une seconde base et le dossier uploads/.'
);

$parts[] = h('2. Méthodologie', 2);
$parts[] = li([
    'Revue statique du code source (PHP, JavaScript, configuration, schémas SQL).',
    'Analyse des flux d\'authentification, d\'autorisation et de gestion des fichiers.',
    'Vérification des en-têtes HTTP de sécurité et des protections Apache (.htaccess).',
    'Identification des données sensibles (mots de passe, IP, fichiers uploadés).',
    'Tests automatisés via install/run_tests.php et contrôle de santé via install/check_health.php.',
]);

$parts[] = h('3. Synthèse exécutive', 2);
$parts[] = p(
    'Plusieurs failles de sécurité ont été identifiées lors de l\'audit initial, notamment le stockage '
    . 'des mots de passe en clair en base, l\'exposition potentielle du dossier uploads/, l\'envoi d\'adresses '
    . 'IP à un service tiers de géolocalisation, et l\'application de la politique de mot de passe lors '
    . 'de la connexion (bloquant les comptes créés avant le renforcement).'
);
$parts[] = p(
    'La majorité des corrections critiques ont été implémentées. L\'application dispose désormais '
    . 'de protections CSRF, de contrôle d\'accès aux fichiers via l\'API, d\'un journal d\'audit admin, '
    . 'de tests CLI et d\'une surveillance de santé. Les mots de passe ne sont plus stockés en clair.'
);

$parts[] = h('4. Failles identifiées (état initial)', 2);
$parts[] = h('4.1 Critiques', 3);
$parts[] = table(
    ['ID', 'Description', 'Impact'],
    [
        ['C1', 'Colonne admin_password_plain en base', 'Fuite massive si accès BDD ou admin compromis'],
        ['C2', 'Mots de passe visibles dans l\'interface admin', 'Exposition permanente des identifiants'],
        ['C3', 'Connexion enregistrait le MDP en clair à chaque login', 'Agrandissement de la surface d\'attaque'],
    ]
);

$parts[] = h('4.2 Élevées / moyennes', 3);
$parts[] = table(
    ['ID', 'Description', 'Impact'],
    [
        ['E1', 'Absence de CSRF sur POST API (corrigé phase 2)', 'Actions forgées depuis un site tiers'],
        ['E2', 'Accès direct possible à uploads/ (corrigé phase 2)', 'Téléchargement non authentifié de PDF/CSV'],
        ['E3', 'Inscription publique non restreinte par défaut', 'Création de comptes non contrôlée'],
        ['M1', 'Fallback copy() sur upload si APP_DEBUG', 'Contournement move_uploaded_file en debug'],
        ['M2', 'Géolocalisation via ip-api.com', 'Transfert d\'IP vers service tiers (RGPD)'],
        ['M3', 'Politique MDP appliquée à la connexion', 'Verrouillage des comptes historiques'],
    ]
);

$parts[] = h('5. Corrections appliquées', 2);
$parts[] = h('5.1 Phase 1 — Authentification et durcissement', 3);
$parts[] = li([
    'ALLOW_PUBLIC_REGISTER = false par défaut (inscription admin uniquement).',
    'Rate limiting login : 5 tentatives / 15 minutes par IP.',
    'Re-vérification is_active et is_admin en base à chaque requête API.',
    'Protection .htaccess sur install/, includes/, config/, uploads/.',
]);
$parts[] = h('5.2 Phase 2 — Sécurité applicative', 3);
$parts[] = li([
    'Jeton CSRF obligatoire sur toutes les requêtes POST JSON.',
    'Fichiers projet servis via api.php?action=project_file (authentification requise).',
    'En-têtes CSP et HSTS (sendSecurityHeaders).',
    'Politique mot de passe : minimum 10 caractères, lettre + chiffre (nouveaux MDP uniquement).',
    'Journal admin_audit_log pour traçabilité des actions sensibles.',
]);
$parts[] = h('5.3 Phase 3 — Fonctionnalités métier', 3);
$parts[] = li([
    'Duplication de projet avec options copy_members et copy_chat.',
    'Prévisualisation CSV/JSON à l\'upload.',
    'Transfert de propriété de projet (transfer_project_owner).',
    'Tableau de bord admin, export CSV utilisateurs (sans MDP), journal audit consultable.',
]);
$parts[] = h('5.4 Phase 4 — Qualité et maintenance', 3);
$parts[] = li([
    'Scripts CLI : install/run_tests.php, install/check_health.php, install/cli_bootstrap.php.',
    'Action API admin_health et module includes/site_health.php.',
    'CHANGELOG.md et README.md avec checklist de déploiement.',
]);
$parts[] = h('5.5 Correctifs sécurité v4 (juin 2026)', 3);
$parts[] = li([
    'Suppression de la colonne admin_password_plain et de tout le code associé.',
    'Migration : php install/migrations/migrate_admin_password.php (DROP COLUMN).',
    'MDP admin renvoyés une seule fois (one_time_password), jamais stockés.',
    'ALLOW_IP_GEOLOOKUP = false par défaut (géoloc tierce désactivée).',
    'Template install/templates/uploads.htaccess à déployer dans uploads/.',
    'Tests security_no_plain_passwords et security_ip_geoloc ajoutés.',
]);
$parts[] = h('5.6 Correctif connexion comptes historiques', 3);
$parts[] = p(
    'Problème signalé : les utilisateurs créés avant le renforcement de la politique de mot de passe '
    . 'ne pouvaient plus se connecter, car validatePassword() était appelée à la connexion.'
);
$parts[] = p(
    'Correction : assertLoginPasswordPresent() remplace validatePassword() dans loginUser(). '
    . 'La politique stricte s\'applique uniquement à l\'inscription, au changement de mot de passe '
    . 'et aux opérations admin. Les anciens comptes peuvent se reconnecter.'
);

$parts[] = h('6. État actuel de la sécurité', 2);
$parts[] = h('6.1 Points forts', 3);
$parts[] = li([
    'Mots de passe hashés (password_hash PHP) — plus de stockage en clair.',
    'Sessions régénérées à la connexion ; jeton CSRF par session.',
    'Contrôle d\'accès projet (propriétaire, éditeur, lecteur).',
    'Fichiers non accessibles en URL directe si uploads/.htaccess déployé.',
    'Journal d\'audit des actions admin.',
    'Tests et surveillance CLI automatisables (cron).',
]);
$parts[] = h('6.2 Points de vigilance', 3);
$parts[] = li([
    'config.php et identifiants MySQL ne doivent jamais être commités.',
    'APP_DEBUG doit rester false en production.',
    'ALLOW_IP_GEOLOOKUP : n\'activer que si le transfert vers ip-api.com est accepté.',
    'Sauvegardes régulières des deux bases MySQL et du dossier uploads/.',
    'Incrémenter ASSETS_VERSION et ?v= HTML à chaque déploiement.',
    'Comptes avec MDP faibles : inciter les utilisateurs à les changer après connexion.',
]);

$parts[] = h('7. Configuration recommandée (config.php)', 2);
$parts[] = table(
    ['Constante', 'Valeur recommandée', 'Rôle'],
    [
        ['APP_DEBUG', 'false', 'Désactive copy() upload et messages détaillés'],
        ['ALLOW_PUBLIC_REGISTER', 'false', 'Comptes créés par admin uniquement'],
        ['ALLOW_IP_GEOLOOKUP', 'false', 'Pas d\'envoi IP vers ip-api.com'],
        ['PASSWORD_MIN_LENGTH', '10', 'Longueur min. nouveaux MDP'],
        ['LOGIN_RATE_LIMIT_MAX', '5', 'Anti brute-force login'],
        ['HOSTING_DISK_QUOTA_MB', 'quota panneau', 'Alerte espace disque'],
        ['ASSETS_VERSION', 'incrémenté', 'Invalidation cache JS/CSS'],
    ]
);

$parts[] = h('8. Checklist de déploiement', 2);
$parts[] = li([
    'config.php présent (jamais versionné) avec chemins includes/ corrects.',
    'HOSTING_DISK_QUOTA_MB renseigné selon le panneau hébergeur.',
    'Migrations exécutées en SSH (php install/migrations/...).',
    'migrate_admin_password.php exécuté si mise à jour depuis version avec MDP clair.',
    'install/ inaccessible via le web (.htaccess présent).',
    'uploads/.htaccess copié depuis install/templates/uploads.htaccess.',
    'ALLOW_PUBLIC_REGISTER = false pour usage interne.',
    'APP_DEBUG = false en production.',
    'php install/run_tests.php — tous les tests passent.',
    'php install/check_health.php --strict — pas d\'alerte bloquante.',
    'Sauvegarde BDD + uploads/ planifiée.',
]);

$parts[] = h('9. Migrations à exécuter (référence)', 2);
$parts[] = table(
    ['Script', 'Objectif'],
    [
        ['migrate_admin_password.php', 'Supprime admin_password_plain (MDP en clair)'],
        ['migrate_admin_audit.php', 'Crée la table admin_audit_log'],
        ['migrate_user_tracking.php', 'Colonnes suivi connexions / sessions'],
        ['migrate_project_sharing.php', 'Partage de projets entre utilisateurs'],
        ['migrate_project_roles.php', 'Rôles éditeur / lecteur'],
        ['migrate_messaging.php', 'Messagerie utilisateurs'],
        ['migrate_template_chat.php', 'Chat par modèle PDF'],
    ]
);

$parts[] = h('10. Recommandations complémentaires', 2);
$parts[] = li([
    'Planifier une rotation périodique des mots de passe admin.',
    'Surveiller le journal admin_audit_log pour actions inhabituelles.',
    'Configurer un cron quotidien : php install/check_health.php --strict.',
    'Exporter mysqldump des bases projets et utilisateurs quotidiennement.',
    'HTTPS obligatoire en production (HSTS déjà envoyé si connexion TLS).',
    'Documenter la procédure de réinitialisation MDP (admin > Réinit. jamais connectés).',
]);

$parts[] = h('11. Conclusion', 2);
$parts[] = p(
    'L\'application Étiq a été significativement durcie sur le plan sécurité. Les risques critiques '
    . 'liés au stockage des mots de passe en clair ont été éliminés. Les mécanismes CSRF, le contrôle '
    . 'd\'accès aux fichiers et le journal d\'audit renforcent la posture de sécurité opérationnelle.'
);
$parts[] = p(
    'Le correctif de connexion garantit la compatibilité avec les comptes historiques tout en maintenant '
    . 'une politique stricte pour les nouveaux mots de passe. Le déploiement doit inclure l\'exécution '
    . 'des migrations, la protection du dossier uploads/ et la vérification via les scripts CLI fournis.'
);
$parts[] = p('— Fin du rapport —');

$contentBody = implode("\n", $parts);
$content = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
  xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"
  xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0"
  office:version="1.2">
  <office:body>
    <office:text>
{$contentBody}
    </office:text>
  </office:body>
</office:document-content>
XML;

/** @param list<array{name: string, data: string, store?: bool}> $entries */
function buildZipArchive(array $entries): string
{
    $out = '';
    $central = '';
    $offset = 0;

    foreach ($entries as $entry) {
        $name = $entry['name'];
        $data = $entry['data'];
        $store = !empty($entry['store']);
        $method = $store ? 0 : 8;
        $compressed = $store ? $data : gzdeflate($data);
        $crc = crc32($data);
        if ($crc < 0) {
            $crc += 0x100000000;
        }
        $size = strlen($data);
        $csize = strlen($compressed);

        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, $method, 0, 0, $crc, $csize, $size, strlen($name), 0);
        $out .= $name . $compressed;

        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, $method, 0, 0, $crc, $csize, $size, strlen($name), 0, 0, 0, 0, 0, $offset);
        $central .= $name;

        $offset += 30 + strlen($name) + $csize;
    }

    $cdSize = strlen($central);
    $out .= $central;
    $out .= pack('VvvvvVVv', 0x06054b50, 0, 0, count($entries), count($entries), $cdSize, $offset, 0);

    return $out;
}

$zipBytes = buildZipArchive([
    ['name' => 'mimetype', 'data' => $mimetype, 'store' => true],
    ['name' => 'META-INF/manifest.xml', 'data' => $manifest],
    ['name' => 'meta.xml', 'data' => $meta],
    ['name' => 'styles.xml', 'data' => $styles],
    ['name' => 'content.xml', 'data' => $content],
]);

if (file_put_contents($output, $zipBytes) === false) {
    fwrite(STDERR, "Impossible d'écrire {$output}\n");
    exit(1);
}

echo 'OK — ' . $output . ' (' . filesize($output) . " octets)\n";

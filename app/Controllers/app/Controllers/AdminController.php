<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{DB, Http, HttpError, View};
use App\Services\{Notifier, OrderService, Stats, UserService};

final class AdminController
{
    use Support;

    public static function dashboard(): void
    {
        Http::guard(['admin']);
        View::render('admin/dashboard', ['s' => Stats::dashboard(), 'title' => 'Tableau de bord']);
    }
    public static function orders(): void
    {
        Http::guard(['admin']);
        $w = []; $p = [];
        $statut = (string)($_GET['statut'] ?? ''); $q = trim((string)($_GET['q'] ?? '')); $d = (string)($_GET['date'] ?? '');
        if ($statut !== '' && isset(statuts()[$statut])) { $w[] = 'c.statut = ?'; $p[] = $statut; }
        if ($q !== '') { $w[] = '(c.code LIKE ? OR u.nom LIKE ? OR u.telephone_whatsapp LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%'; array_push($p, $like, $like, $like); }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) { $w[] = 'c.date_collecte = ?'; $p[] = $d; }
        $orders = DB::all('SELECT c.*, u.nom AS client_nom, u.telephone_whatsapp AS client_tel FROM commande c JOIN utilisateur u ON u.id_utilisateur = c.id_client'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY c.id_commande DESC LIMIT 100', $p);
        View::render('admin/orders', ['orders' => $orders, 'f' => ['statut' => $statut, 'q' => $q, 'date' => $d], 'title' => 'Commandes']);
    }
    public static function order(string $id): void
    {
        Http::guard(['admin']);
        $o = OrderService::details((int)$id);
        if (!$o) throw new HttpError(404, 'Commande introuvable.');
        $agents = DB::all("SELECT id_utilisateur, nom FROM utilisateur WHERE role = 'agent' AND actif = 1 ORDER BY nom");
        View::render('admin/order', ['o' => $o, 'agents' => $agents, 'title' => 'Commande ' . $o['code']]);
    }
    public static function assign(string $id): void
    {
        $u = Http::guard(['admin']);
        self::attempt(fn() => OrderService::assign((int)$id, (int)($_POST['id_agent'] ?? 0), (string)($_POST['type'] ?? ''), $u), 'Agent affecté.', '/admin/commande/' . (int)$id);
    }
    public static function cancel(string $id): void
    {
        $u = Http::guard(['admin']);
        self::attempt(fn() => OrderService::cancel((int)$id, $u), 'Commande annulée.', '/admin/commande/' . (int)$id);
    }

    // ---- services et tarifs (RF13)
    public static function services(): void
    {
        Http::guard(['admin']);
        View::render('admin/services', ['services' => DB::all('SELECT * FROM service ORDER BY actif DESC, nom_service'), 'errors' => self::errors(), 'title' => 'Services et tarifs']);
    }
    public static function serviceSave(): void
    {
        Http::guard(['admin']);
        self::attempt(function () {
            $id = (int)($_POST['id_service'] ?? 0);
            $nom = trim((string)($_POST['nom_service'] ?? '')); $unite = trim((string)($_POST['unite'] ?? ''));
            $prix = str_replace([' ', ','], ['', '.'], (string)($_POST['prix_unitaire'] ?? ''));
            $err = [];
            if ($nom === '' || mb_strlen($nom) > 80) $err['nom_service'] = 'Nom obligatoire (80 caractères maximum).';
            if ($unite === '' || mb_strlen($unite) > 20) $err['unite'] = 'Unité obligatoire (ex. pièce, kg).';
            if (!is_numeric($prix) || (float)$prix <= 0) $err['prix_unitaire'] = 'Prix invalide.';
            if ($err) throw new HttpError(422, 'Le formulaire contient des erreurs.', $err);
            $actif = !empty($_POST['actif']) ? 1 : 0;
            if ($id) DB::exec('UPDATE service SET nom_service = ?, prix_unitaire = ?, unite = ?, actif = ? WHERE id_service = ?', [$nom, $prix, $unite, $actif, $id]);
            else DB::exec('INSERT INTO service (nom_service, prix_unitaire, unite, actif) VALUES (?,?,?,?)', [$nom, $prix, $unite, 1]);
        }, 'Service enregistré. Les commandes déjà passées gardent leur ancien prix.', '/admin/services', '/admin/services');
    }

    // ---- utilisateurs (RF13)
    public static function users(): void
    {
        Http::guard(['admin']);
        $role = (string)($_GET['role'] ?? '');
        $users = DB::all('SELECT * FROM utilisateur' . (in_array($role, ['client', 'agent', 'admin'], true) ? ' WHERE role = ?' : '') . ' ORDER BY role, nom', in_array($role, ['client', 'agent', 'admin'], true) ? [$role] : []);
        View::render('admin/users', ['users' => $users, 'role' => $role, 'errors' => self::errors(), 'title' => 'Utilisateurs']);
    }
    public static function userCreate(): void
    {
        Http::guard(['admin']);
        $role = in_array($_POST['role'] ?? '', ['client', 'agent', 'admin'], true) ? $_POST['role'] : 'agent';
        self::attempt(fn() => UserService::create($_POST, $role), 'Compte créé.', '/admin/utilisateurs', '/admin/utilisateurs');
    }
    public static function userToggle(string $id): void
    {
        $me = Http::guard(['admin']);
        self::attempt(function () use ($id, $me) {
            if ((int)$id === (int)$me['id_utilisateur']) throw new HttpError(409, 'Vous ne pouvez pas désactiver votre propre compte.');
            DB::exec('UPDATE utilisateur SET actif = CASE WHEN actif = 1 THEN 0 ELSE 1 END WHERE id_utilisateur = ?', [(int)$id]);
        }, 'Compte mis à jour.', '/admin/utilisateurs');
    }
    public static function userPassword(string $id): void
    {
        Http::guard(['admin']);
        self::attempt(function () use ($id) {
            $p = (string)($_POST['mot_de_passe'] ?? '');
            if (mb_strlen($p) < 8) throw new HttpError(422, 'Le mot de passe doit contenir au moins 8 caractères.');
            DB::exec('UPDATE utilisateur SET mot_de_passe_hash = ? WHERE id_utilisateur = ?', [password_hash($p, PASSWORD_BCRYPT), (int)$id]);
        }, 'Mot de passe réinitialisé.', '/admin/utilisateurs');
    }

    // ---- notifications WhatsApp (RF12)
    public static function notifications(): void
    {
        Http::guard(['admin']);
        $f = (string)($_GET['statut'] ?? '');
        $rows = DB::all('SELECT n.*, c.code, u.nom AS client_nom FROM notification n JOIN commande c ON c.id_commande = n.id_commande JOIN utilisateur u ON u.id_utilisateur = c.id_client'
            . ($f !== '' ? ' WHERE n.statut_envoi = ?' : '') . ' ORDER BY n.id_notification DESC LIMIT 100', $f !== '' ? [$f] : []);
        View::render('admin/notifications', ['rows' => $rows, 'f' => $f, 'title' => 'Messages WhatsApp']);
    }
    public static function notificationRetry(string $id): void
    {
        Http::guard(['admin']);
        self::attempt(function () use ($id) {
            if (!Notifier::retry((int)$id)) throw new HttpError(409, 'Ce message ne peut pas être relancé (pas en échec, ou pas de consentement).');
        }, 'Nouvel envoi tenté. Vérifiez le statut dans la liste.', '/admin/notifications');
    }
}

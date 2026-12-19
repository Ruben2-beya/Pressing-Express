<h1>Pressing Express - Tableau de bord</h1>
<p>Bienvenue sur la gestion du pressing</p>
<ul>
  <li><a href="/orders">Voir les commandes</a></li>
  <li><a href="/clients">Voir les clients</a></li>
  <li><a href="/admin">Administration</a></li>
</ul>
<p>Commandes en cours : <?php echo count($orders ?? []); ?></p>

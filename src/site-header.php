<header class="site-header">
<a class="brand" href="index.php"><span class="brand-mark">BB</span><span class="brand-lockup"><strong>Clubhouse</strong><small><?=e(t('IL TUO CLUB · LA TUA LEGA'))?></small></span></a>
<nav class="primary-nav" aria-label="<?=e(t('Navigazione principale'))?>" data-section="<?=e($navSection??'home')?>">
<?php foreach(['home'=>['Home','index.php'],'leagues'=>['Leghe','index.php?view=leagues'],'teams'=>['Squadre','index.php?view=teams'],'information'=>['Informazioni','information.php']] as $section=>[$label,$url]): ?>
<a href="<?=e($url)?>" data-section="<?=e($section)?>"<?=($navSection??'home')===$section?' aria-current="location"':''?>><?=e(t($label))?></a>
<?php endforeach ?>
</nav>
<div class="header-account">
<?php if($me): ?><span class="coach-name"><?=e($me['name'])?></span><form method="post" action="index.php"><?=token()?><input type="hidden" name="action" value="logout"><button class="quiet"><?=e(t('Esci'))?></button></form>
<?php else: ?><a class="button quiet" href="index.php#accesso"><?=e(t('Accedi / Registrati'))?></a><?php endif ?>
</div>
</header>
<script src="navigation.js" defer></script>

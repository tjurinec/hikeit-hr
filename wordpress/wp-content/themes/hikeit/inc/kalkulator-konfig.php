<?php
/** Postavke kalkulatora zarade izleta: sve što se može promijeniti je ovdje, ne u kodu. */
return array(
	'vozila' => array(
		'autobus' => array( 'naziv' => 'Autobus', 'sjedala' => 50, 'sjedala_uredivo' => true, 'potrosnja' => 28, 'gorivo' => 'dizel' ),
		'kombi'   => array( 'naziv' => 'Kombi', 'sjedala' => 9, 'sjedala_uredivo' => false, 'potrosnja' => 10, 'gorivo' => 'dizel' ),
		'auto'    => array( 'naziv' => 'Auto', 'sjedala' => 4, 'sjedala_uredivo' => false, 'potrosnja' => 7, 'gorivo' => 'benzin' ),
	),
	'vodici_zadano'  => 2,
	'min_gostiju'    => 5, // ispod toga za kombi: ispod minimuma za održavanje
	'preporuka_vodica' => 2,
	'gorivo' => array(
		// Najniža (osnovna) cijena u tablici na stranici; eurodizel i eurosuper 95.
		'izvor'    => 'https://nafta.hr/',
		'odjeljci' => array( 'dizel' => 'eurodiesel', 'benzin' => 'eurosuper_95' ),
		'trajanje' => DAY_IN_SECONDS, // predmemorija najviše 24 h
		'ponovi_nakon_greske' => 15 * MINUTE_IN_SECONDS,
	),
);

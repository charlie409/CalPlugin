<?php
/**
 * Calendar interface strings and language choices.
 *
 * @package CalPlugin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public calendar copy.
 */
class CalPlugin_Strings {

	/**
	 * Languages an owner can choose.
	 *
	 * @return array
	 */
	public static function languages() {
		return array(
			''      => __( 'Site language', 'calplugin' ),
			'en_US' => 'English (United States)',
			'en_GB' => 'English (United Kingdom)',
			'es_ES' => 'Español',
			'fr_FR' => 'Français',
			'de_DE' => 'Deutsch',
			'it_IT' => 'Italiano',
			'pt_PT' => 'Português',
		);
	}

	/**
	 * Default English strings used by the public calendar.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'month'          => 'Month',
			'week'           => 'Week',
			'list'           => 'List',
			'grid'           => 'Grid',
			'masonry'        => 'Masonry',
			'carousel'       => 'Carousel',
			'slider'         => 'Slider',
			'day'            => 'Day',
			'today'          => 'Today',
			'search'         => 'Search events',
			'date'           => 'Date',
			'venue'          => 'Venue',
			'showMore'       => 'Show More',
			'showLess'       => 'Show Less',
			'anyDate'        => 'Any date',
			'todayFilter'    => 'Today',
			'tomorrow'       => 'Tomorrow',
			'thisWeek'       => 'This week',
			'thisMonth'      => 'This month',
			'nextMonth'      => 'Next month',
			'eventType'      => 'Event Type',
			'location'       => 'Location',
			'host'           => 'Host',
			'allTypes'       => 'All types',
			'allLocations'   => 'All locations',
			'allHosts'       => 'All hosts',
			'allDay'         => 'All day',
			'more'           => 'more',
			'when'           => 'When',
			'where'          => 'Where',
			'directions'     => 'Get Directions',
			'addCalendar'    => 'Add to Calendar',
			'google'         => 'Google Calendar',
			'ics'            => 'Download .ics',
			'shareLabel'     => 'Share',
			'copyLink'       => 'Copy Link',
			'copied'         => 'Link copied',
			'email'          => 'Invite via Email',
			'close'          => 'Close',
			'previous'       => 'Previous',
			'next'           => 'Next',
			'loading'        => 'Loading events…',
			'print'          => 'Print',
			'filters'        => 'Filters',
			'tags'           => 'Tags',
			'previousEvents' => 'Previous Events',
			'nextEvents'     => 'Next Events',
		);
	}

	/**
	 * Translated packs for the language control.
	 *
	 * @return array
	 */
	public static function packs() {
		return array(
			'es_ES' => array(
				'today' => 'Hoy', 'search' => 'Buscar eventos', 'showMore' => 'Mostrar más', 'showLess' => 'Mostrar menos',
				'eventType' => 'Tipo de evento', 'venue' => 'Lugar', 'host' => 'Anfitrión', 'allDay' => 'Todo el día',
				'when' => 'Cuándo', 'where' => 'Dónde', 'directions' => 'Cómo llegar', 'addCalendar' => 'Añadir al calendario',
				'shareLabel' => 'Compartir', 'copyLink' => 'Copiar enlace', 'copied' => 'Enlace copiado', 'email' => 'Invitar por correo',
				'close' => 'Cerrar', 'print' => 'Imprimir', 'filters' => 'Filtros', 'tags' => 'Etiquetas',
				'previousEvents' => 'Eventos anteriores', 'nextEvents' => 'Eventos siguientes', 'loading' => 'Cargando eventos…',
			),
			'fr_FR' => array(
				'today' => 'Aujourd’hui', 'search' => 'Rechercher des événements', 'showMore' => 'Afficher plus', 'showLess' => 'Afficher moins',
				'eventType' => 'Type d’événement', 'venue' => 'Lieu', 'host' => 'Hôte', 'allDay' => 'Toute la journée',
				'when' => 'Quand', 'where' => 'Où', 'directions' => 'Itinéraire', 'addCalendar' => 'Ajouter au calendrier',
				'shareLabel' => 'Partager', 'copyLink' => 'Copier le lien', 'copied' => 'Lien copié', 'email' => 'Inviter par e-mail',
				'close' => 'Fermer', 'print' => 'Imprimer', 'filters' => 'Filtres', 'tags' => 'Tags',
				'previousEvents' => 'Événements précédents', 'nextEvents' => 'Événements suivants', 'loading' => 'Chargement des événements…',
			),
			'de_DE' => array(
				'today' => 'Heute', 'search' => 'Veranstaltungen suchen', 'showMore' => 'Mehr anzeigen', 'showLess' => 'Weniger anzeigen',
				'eventType' => 'Veranstaltungstyp', 'venue' => 'Ort', 'host' => 'Gastgeber', 'allDay' => 'Ganztägig',
				'when' => 'Wann', 'where' => 'Wo', 'directions' => 'Route', 'addCalendar' => 'Zum Kalender hinzufügen',
				'shareLabel' => 'Teilen', 'copyLink' => 'Link kopieren', 'copied' => 'Link kopiert', 'email' => 'Per E-Mail einladen',
				'close' => 'Schließen', 'print' => 'Drucken', 'filters' => 'Filter', 'tags' => 'Tags',
				'previousEvents' => 'Vorherige Termine', 'nextEvents' => 'Nächste Termine', 'loading' => 'Termine werden geladen…',
			),
			'it_IT' => array(
				'today' => 'Oggi', 'search' => 'Cerca eventi', 'showMore' => 'Mostra altro', 'showLess' => 'Mostra meno',
				'eventType' => 'Tipo di evento', 'venue' => 'Luogo', 'host' => 'Organizzatore', 'allDay' => 'Tutto il giorno',
				'when' => 'Quando', 'where' => 'Dove', 'directions' => 'Indicazioni', 'addCalendar' => 'Aggiungi al calendario',
				'shareLabel' => 'Condividi', 'copyLink' => 'Copia link', 'copied' => 'Link copiato', 'email' => 'Invita via email',
				'close' => 'Chiudi', 'print' => 'Stampa', 'filters' => 'Filtri', 'tags' => 'Tag',
				'previousEvents' => 'Eventi precedenti', 'nextEvents' => 'Eventi successivi', 'loading' => 'Caricamento eventi…',
			),
			'pt_PT' => array(
				'today' => 'Hoje', 'search' => 'Pesquisar eventos', 'showMore' => 'Mostrar mais', 'showLess' => 'Mostrar menos',
				'eventType' => 'Tipo de evento', 'venue' => 'Local', 'host' => 'Anfitrião', 'allDay' => 'Todo o dia',
				'when' => 'Quando', 'where' => 'Onde', 'directions' => 'Como chegar', 'addCalendar' => 'Adicionar ao calendário',
				'shareLabel' => 'Partilhar', 'copyLink' => 'Copiar ligação', 'copied' => 'Ligação copiada', 'email' => 'Convidar por email',
				'close' => 'Fechar', 'print' => 'Imprimir', 'filters' => 'Filtros', 'tags' => 'Etiquetas',
				'previousEvents' => 'Eventos anteriores', 'nextEvents' => 'Eventos seguintes', 'loading' => 'A carregar eventos…',
			),
		);
	}

	/**
	 * Strings for the public calendar.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function for_settings( $settings ) {
		$strings  = self::defaults();
		$language = isset( $settings['calendar_language'] ) ? $settings['calendar_language'] : '';
		$packs    = self::packs();
		if ( $language && isset( $packs[ $language ] ) ) {
			$strings = array_merge( $strings, $packs[ $language ] );
		} else {
			foreach ( $strings as $key => $label ) {
				$strings[ $key ] = __( $label, 'calplugin' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			}
		}
		$overrides = isset( $settings['text_overrides'] ) && is_array( $settings['text_overrides'] ) ? $settings['text_overrides'] : array();
		foreach ( $overrides as $key => $value ) {
			if ( isset( $strings[ $key ] ) && '' !== trim( (string) $value ) ) {
				$strings[ $key ] = sanitize_text_field( $value );
			}
		}
		return $strings;
	}

	/**
	 * Locale used for dates.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function locale( $settings ) {
		$language = isset( $settings['calendar_language'] ) ? $settings['calendar_language'] : '';
		if ( $language ) {
			return str_replace( '_', '-', $language );
		}
		return str_replace( '_', '-', get_locale() );
	}
}

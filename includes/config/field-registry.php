<?php
/**
 * Native Rondo field registry.
 *
 * This PHP configuration is the source of truth for static field definitions.
 */

$sponsor_role_labels = \Rondo\Config\ClubConfig::get_sponsor_role_labels();

$config = array (
  'computed_top_level' => 
  array (
    'commissie' => 
    array (
      0 => 'member_count',
    ),
    'person' => 
    array (
      0 => 'is_deceased',
      1 => 'birth_year',
    ),
    'team' => 
    array (
      0 => 'player_count',
      1 => 'staff_count',
    ),
  ),
  'contexts' => 
  array (
    'commissie' => 
    array (
      'fields' => 
      array (
        'contact_info' => 
        array (
          'button_label' => 'Add Contact Method',
          'canonical_name' => 'contact_info',
          'key' => 'field_commissie_contact_info',
          'label' => 'Contact Information',
          'layout' => 'table',
          'name' => 'contact_info',
          'storage_name' => 'contact_info',
          'sub_fields' => 
          array (
            'contact_label' => 
            array (
              'canonical_name' => 'contact_label',
              'key' => 'field_commissie_contact_label',
              'label' => 'Label',
              'name' => 'contact_label',
              'placeholder' => 'e.g., Chair, Secretary',
              'storage_name' => 'contact_label',
              'type' => 'text',
            ),
            'contact_type' => 
            array (
              'canonical_name' => 'contact_type',
              'choices' => 
              array (
                'address' => 'Address',
                'email' => 'Email',
                'other' => 'Other',
                'phone' => 'Phone',
              ),
              'key' => 'field_commissie_contact_type',
              'label' => 'Type',
              'name' => 'contact_type',
              'storage_name' => 'contact_type',
              'type' => 'select',
            ),
            'contact_value' => 
            array (
              'canonical_name' => 'contact_value',
              'key' => 'field_commissie_contact_value',
              'label' => 'Value',
              'name' => 'contact_value',
              'storage_name' => 'contact_value',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'dagen_flexibel' => 
        array (
          'canonical_name' => 'dagen_flexibel',
          'instructions' => 'Gebeurt dit vooral op vaste dagen of is het flexibel?',
          'key' => 'field_commissie_dagen_flexibel',
          'label' => 'Dagen / flexibiliteit',
          'name' => 'dagen_flexibel',
          'placeholder' => 'Bijv. \'Voornamelijk op zaterdag\' of \'Flexibel\'',
          'storage_name' => 'dagen_flexibel',
          'type' => 'text',
        ),
        'lange_omschrijving' => 
        array (
          'canonical_name' => 'lange_omschrijving',
          'instructions' => 'Een uitgebreide omschrijving van deze commissie.',
          'key' => 'field_commissie_lange_omschrijving',
          'label' => 'Uitgebreide omschrijving',
          'name' => 'lange_omschrijving',
          'new_lines' => 'wpautop',
          'rows' => 5,
          'storage_name' => 'lange_omschrijving',
          'type' => 'textarea',
        ),
        'max_leden' => 
        array (
          'canonical_name' => 'max_leden',
          'instructions' => 'Maximaal aantal leden in deze commissie.',
          'key' => 'field_commissie_max_leden',
          'label' => 'Maximum aantal leden',
          'min' => 0,
          'name' => 'max_leden',
          'storage_name' => 'max_leden',
          'type' => 'number',
        ),
        'max_wachtlijst' => 
        array (
          'canonical_name' => 'max_wachtlijst',
          'instructions' => 'Maximaal aantal personen op de wachtlijst.',
          'key' => 'field_commissie_max_wachtlijst',
          'label' => 'Maximum aantal op wachtlijst',
          'min' => 0,
          'name' => 'max_wachtlijst',
          'storage_name' => 'max_wachtlijst',
          'type' => 'number',
        ),
        'taakomschrijving' => 
        array (
          'canonical_name' => 'taakomschrijving',
          'instructions' => 'Wat doet een lid van deze commissie?',
          'key' => 'field_commissie_taakomschrijving',
          'label' => 'Taakomschrijving',
          'name' => 'taakomschrijving',
          'new_lines' => 'wpautop',
          'rows' => 5,
          'storage_name' => 'taakomschrijving',
          'type' => 'textarea',
        ),
        'uren_aantal' => 
        array (
          'canonical_name' => 'uren_aantal',
          'instructions' => 'Geschatte tijdsinvestering voor een lid.',
          'key' => 'field_commissie_uren_aantal',
          'label' => 'Geschat aantal uren',
          'min' => 0,
          'name' => 'uren_aantal',
          'step' => 0.5,
          'storage_name' => 'uren_aantal',
          'type' => 'number',
        ),
        'uren_periode' => 
        array (
          'ajax' => 0,
          'allow_null' => 1,
          'canonical_name' => 'uren_periode',
          'choices' => 
          array (
            'maand' => 'Per maand',
            'week' => 'Per week',
          ),
          'default_value' => '',
          'instructions' => 'Per welke periode geldt het aantal uren?',
          'key' => 'field_commissie_uren_periode',
          'label' => 'Periode',
          'multiple' => 0,
          'name' => 'uren_periode',
          'placeholder' => '',
          'return_format' => 'value',
          'storage_name' => 'uren_periode',
          'type' => 'select',
          'ui' => 0,
        ),
        'website' => 
        array (
          'canonical_name' => 'website',
          'key' => 'field_commissie_website',
          'label' => 'Website',
          'name' => 'website',
          'storage_name' => 'website',
          'type' => 'url',
        ),
      ),
      'kind' => 'post',
    ),
    'dienst_shift' => 
    array (
      'fields' => 
      array (
        'assigned_persons' => 
        array (
          'canonical_name' => 'assigned_persons',
          'filters' => 
          array (
            0 => 'search',
          ),
          'instructions' => 'Personen die deze inschrijftaak uitvoeren.',
          'key' => 'field_dienst_shift_assigned_persons',
          'label' => 'Toegewezen vrijwilligers',
          'max' => 0,
          'min' => 0,
          'name' => 'assigned_persons',
          'post_type' => 
          array (
            0 => 'person',
          ),
          'return_format' => 'id',
          'storage_name' => 'assigned_persons',
          'type' => 'relationship',
        ),
        'capacity' => 
        array (
          'canonical_name' => 'capacity',
          'default_value' => 1,
          'instructions' => 'Aantal vrijwilligers benodigd. Snapshot van template op moment van expansie.',
          'key' => 'field_dienst_shift_capacity',
          'label' => 'Capaciteit',
          'min' => 0,
          'name' => 'capacity',
          'step' => 1,
          'storage_name' => 'capacity',
          'type' => 'number',
        ),
        'dienst_type_id' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'dienst_type_id',
          'instructions' => 'Welke inschrijftaak is dit?',
          'key' => 'field_dienst_shift_dienst_type',
          'label' => 'Inschrijftaak',
          'multiple' => 0,
          'name' => 'dienst_type_id',
          'post_type' => 
          array (
            0 => 'dienst_type',
          ),
          'required' => 1,
          'return_format' => 'id',
          'storage_name' => 'dienst_type_id',
          'type' => 'post_object',
          'ui' => 1,
        ),
        'end_datetime' => 
        array (
          'canonical_name' => 'end_datetime',
          'display_format' => 'd-m-Y H:i',
          'first_day' => 1,
          'instructions' => 'Wanneer eindigt de inschrijftaak?',
          'key' => 'field_dienst_shift_end_datetime',
          'label' => 'Einde',
          'name' => 'end_datetime',
          'required' => 1,
          'return_format' => 'Y-m-d H:i:s',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'end_datetime',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'iva_waived' => 
        array (
          'canonical_name' => 'iva_waived',
          'default_value' => 0,
          'instructions' => 'Aanvinken als er bij deze specifieke inschrijftaak geen alcohol geschonken wordt (bv. zaterdag voor 15:00). Overschrijft de IVA-eis voor uitsluitend deze planning.',
          'key' => 'field_dienst_shift_iva_waived',
          'label' => 'IVA niet vereist voor deze inschrijftaak',
          'name' => 'iva_waived',
          'storage_name' => 'iva_waived',
          'type' => 'true_false',
          'ui' => 1,
        ),
        'notes' => 
        array (
          'canonical_name' => 'notes',
          'instructions' => 'Vrij toelichtingsveld.',
          'key' => 'field_dienst_shift_notes',
          'label' => 'Notities',
          'name' => 'notes',
          'new_lines' => '',
          'rows' => 2,
          'storage_name' => 'notes',
          'type' => 'textarea',
        ),
        'start_datetime' => 
        array (
          'canonical_name' => 'start_datetime',
          'display_format' => 'd-m-Y H:i',
          'first_day' => 1,
          'instructions' => 'Wanneer begint de inschrijftaak?',
          'key' => 'field_dienst_shift_start_datetime',
          'label' => 'Start',
          'name' => 'start_datetime',
          'required' => 1,
          'return_format' => 'Y-m-d H:i:s',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'start_datetime',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'status' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'status',
          'choices' => 
          array (
            'geannuleerd' => 'Geannuleerd',
            'open' => 'Open',
            'vol' => 'Vol',
            'voltooid' => 'Voltooid',
          ),
          'default_value' => 'open',
          'instructions' => 'Huidige status van de inschrijftaak.',
          'key' => 'field_dienst_shift_status',
          'label' => 'Status',
          'multiple' => 0,
          'name' => 'status',
          'required' => 1,
          'return_format' => 'value',
          'storage_name' => 'status',
          'type' => 'select',
          'ui' => 0,
        ),
        'template_id' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'template_id',
          'instructions' => 'Welk sjabloon heeft deze inschrijftaak uitgerold? Leeg = los ingepland.',
          'key' => 'field_dienst_shift_template',
          'label' => 'Sjabloon (optioneel)',
          'multiple' => 0,
          'name' => 'template_id',
          'post_type' => 
          array (
            0 => 'shift_template',
          ),
          'return_format' => 'id',
          'storage_name' => 'template_id',
          'type' => 'post_object',
          'ui' => 1,
        ),
      ),
      'kind' => 'post',
    ),
    'dienst_type' => 
    array (
      'fields' => 
      array (
        'cancellation_early_email_body' => 
        array (
          'canonical_name' => 'cancellation_early_email_body',
          'default_value' => 'Hoi {naam},

Je inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd} gaat helaas niet door.

Deze annulering is minimaal 48 uur voor aanvang doorgegeven. De inschrijftaak telt daarom niet mee voor je vrijwilligersplicht. Kies een nieuwe inschrijftaak via Rondo.',
          'instructions' => 'Beschikbare variabelen: {naam}, {dienst}, {datum}, {tijd}, {eindtijd}, {medevrijwilligers}.',
          'key' => 'field_dienst_type_cancellation_early_email_body',
          'label' => 'Tekst annulering minimaal 48 uur vooraf',
          'name' => 'cancellation_early_email_body',
          'new_lines' => '',
          'rows' => 8,
          'storage_name' => 'cancellation_early_email_body',
          'type' => 'textarea',
        ),
        'cancellation_early_email_subject' => 
        array (
          'canonical_name' => 'cancellation_early_email_subject',
          'default_value' => 'Je inschrijftaak {dienst} op {datum} gaat niet door',
          'instructions' => 'Onderwerp wanneer een inschrijftaak minimaal 48 uur voor aanvang wordt geannuleerd en niet meetelt.',
          'key' => 'field_dienst_type_cancellation_early_email_subject',
          'label' => 'Onderwerp annulering minimaal 48 uur vooraf',
          'name' => 'cancellation_early_email_subject',
          'storage_name' => 'cancellation_early_email_subject',
          'type' => 'text',
        ),
        'cancellation_last_minute_email_body' => 
        array (
          'canonical_name' => 'cancellation_last_minute_email_body',
          'default_value' => 'Hoi {naam},

Je inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd} gaat helaas niet door.

Deze annulering is minder dan 48 uur voor aanvang doorgegeven. De inschrijftaak telt daarom wel mee voor je vrijwilligersplicht. Je hoeft hiervoor geen nieuwe inschrijftaak te kiezen.',
          'instructions' => 'Beschikbare variabelen: {naam}, {dienst}, {datum}, {tijd}, {eindtijd}, {medevrijwilligers}.',
          'key' => 'field_dienst_type_cancellation_last_minute_email_body',
          'label' => 'Tekst annulering binnen 48 uur',
          'name' => 'cancellation_last_minute_email_body',
          'new_lines' => '',
          'rows' => 8,
          'storage_name' => 'cancellation_last_minute_email_body',
          'type' => 'textarea',
        ),
        'cancellation_last_minute_email_subject' => 
        array (
          'canonical_name' => 'cancellation_last_minute_email_subject',
          'default_value' => 'Je inschrijftaak {dienst} op {datum} gaat niet door',
          'instructions' => 'Onderwerp wanneer een inschrijftaak binnen 48 uur voor aanvang wordt geannuleerd en wel meetelt.',
          'key' => 'field_dienst_type_cancellation_last_minute_email_subject',
          'label' => 'Onderwerp annulering binnen 48 uur',
          'name' => 'cancellation_last_minute_email_subject',
          'storage_name' => 'cancellation_last_minute_email_subject',
          'type' => 'text',
        ),
        'assignment_email_subject' =>
        array (
          'canonical_name' => 'assignment_email_subject',
          'default_value' => 'Dienst toegewezen: {dienst} op {datum}',
          'instructions' => 'Variabelen: {naam}, {dienst}, {datum}, {tijd}, {eindtijd}, {medevrijwilligers}. Leeg gebruikt de standaardtekst.',
          'key' => 'field_dienst_type_assignment_email_subject',
          'label' => 'Onderwerp toewijzingsmail',
          'name' => 'assignment_email_subject',
          'storage_name' => 'assignment_email_subject',
          'type' => 'text',
        ),
        'assignment_email_body' =>
        array (
          'canonical_name' => 'assignment_email_body',
          'default_value' => 'Hoi {naam},

Je bent ingedeeld voor {dienst} op {datum} van {tijd} tot {eindtijd}.

Je bent zelf verantwoordelijk voor deze dienst. Je mag iemand anders regelen of onderling ruilen. Geef dit altijd door aan de accommodatiemanager. Je blijft eindverantwoordelijk voor de invulling van je dienst.

Zelf afmelden via Rondo kan tot drie weken voor aanvang. Daarna regel je vervanging of ruil via de accommodatiemanager.',
          'instructions' => 'Variabelen: {naam}, {dienst}, {datum}, {tijd}, {eindtijd}, {medevrijwilligers}. Leeg gebruikt de standaardtekst.',
          'key' => 'field_dienst_type_assignment_email_body',
          'label' => 'Tekst toewijzingsmail',
          'name' => 'assignment_email_body',
          'storage_name' => 'assignment_email_body',
          'type' => 'textarea',
        ),
        'color' => 
        array (
          'canonical_name' => 'color',
          'default_value' => '#6b7280',
          'instructions' => 'Kleur voor de kalender-UI.',
          'key' => 'field_dienst_type_color',
          'label' => 'Kleur',
          'name' => 'color',
          'storage_name' => 'color',
          'type' => 'color_picker',
        ),
        'default_capacity' => 
        array (
          'canonical_name' => 'default_capacity',
          'default_value' => 1,
          'instructions' => 'Standaard aantal personen per inschrijftaak. 0 = onbeperkt.',
          'key' => 'field_dienst_type_default_capacity',
          'label' => 'Standaard capaciteit',
          'min' => 0,
          'name' => 'default_capacity',
          'step' => 1,
          'storage_name' => 'default_capacity',
          'type' => 'number',
        ),
        'description' => 
        array (
          'canonical_name' => 'description',
          'instructions' => 'Korte uitleg van wat deze inschrijftaak inhoudt. Zichtbaar voor vrijwilligers bij het aanmelden.',
          'key' => 'field_dienst_type_description',
          'label' => 'Omschrijving',
          'name' => 'description',
          'new_lines' => '',
          'rows' => 3,
          'storage_name' => 'description',
          'type' => 'textarea',
        ),
        'iva_required' => 
        array (
          'canonical_name' => 'iva_required',
          'default_value' => 0,
          'instructions' => 'Aanvinken als deze inschrijftaak een goedgekeurd IVA-certificaat of diploma Sociale Hygiëne vereist.',
          'key' => 'field_dienst_type_iva_required',
          'label' => 'IVA / Sociale Hygiëne vereist',
          'name' => 'iva_required',
          'storage_name' => 'iva_required',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'reminder_email_body' => 
        array (
          'canonical_name' => 'reminder_email_body',
          'default_value' => 'Hoi {naam},

Dit is een herinnering voor je inschrijftaak {dienst} op {datum} van {tijd} tot {eindtijd}.

Je doet deze inschrijftaak samen met {medevrijwilligers}.',
          'instructions' => 'Beschikbare variabelen: {naam}, {dienst}, {datum}, {tijd}, {eindtijd}, {medevrijwilligers}.',
          'key' => 'field_dienst_type_reminder_email_body',
          'label' => 'Tekst herinneringsmail',
          'name' => 'reminder_email_body',
          'new_lines' => '',
          'rows' => 8,
          'storage_name' => 'reminder_email_body',
          'type' => 'textarea',
        ),
        'reminder_email_subject' => 
        array (
          'canonical_name' => 'reminder_email_subject',
          'default_value' => 'Herinnering: {dienst} op {datum}',
          'instructions' => 'Onderwerp voor de herinneringen 2 weken, 1 week en 2 dagen voor de inschrijftaak.',
          'key' => 'field_dienst_type_reminder_email_subject',
          'label' => 'Onderwerp herinneringsmail',
          'name' => 'reminder_email_subject',
          'storage_name' => 'reminder_email_subject',
          'type' => 'text',
        ),
        'required_pool' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'required_pool',
          'instructions' => 'Optioneel: alleen leden van deze poule kunnen aanmelden (bv. Schoonmaakpoule).',
          'key' => 'field_dienst_type_required_pool',
          'label' => 'Vereiste poule',
          'multiple' => 0,
          'name' => 'required_pool',
          'post_type' => 
          array (
            0 => 'commissie',
          ),
          'return_format' => 'id',
          'storage_name' => 'required_pool',
          'type' => 'post_object',
          'ui' => 1,
        ),
        'sleutel_involved' => 
        array (
          'canonical_name' => 'sleutel_involved',
          'default_value' => 0,
          'instructions' => 'Aanvinken als deze inschrijftaak met sleutels werkt.',
          'key' => 'field_dienst_type_sleutel_involved',
          'label' => 'Sleutel betrokken',
          'name' => 'sleutel_involved',
          'storage_name' => 'sleutel_involved',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'survey_id' => array (
          'canonical_name' => 'survey_id', 'default_value' => 0, 'key' => 'field_dienst_type_survey_id',
          'label' => 'Rondo-enquête', 'name' => 'survey_id', 'storage_name' => 'survey_id', 'type' => 'integer', 'min' => 0,
        ),
        'survey_email_body' => 
        array (
          'canonical_name' => 'survey_email_body',
          'default_value' => 'Hoi {naam},

Bedankt voor je inzet bij {dienst}. We horen graag hoe de inschrijftaak is verlopen. Wil je onze korte enquête invullen?',
          'instructions' => 'Beschikbare variabelen: {naam}, {dienst}, {datum}, {tijd}, {eindtijd}, {medevrijwilligers}.',
          'key' => 'field_dienst_type_survey_email_body',
          'label' => 'Tekst enquêtemail',
          'name' => 'survey_email_body',
          'new_lines' => '',
          'rows' => 8,
          'storage_name' => 'survey_email_body',
          'type' => 'textarea',
        ),
        'survey_email_subject' => 
        array (
          'canonical_name' => 'survey_email_subject',
          'default_value' => 'Hoe ging je inschrijftaak {dienst}?',
          'instructions' => 'Onderwerp van de e-mail die één dag na de inschrijftaak wordt verstuurd.',
          'key' => 'field_dienst_type_survey_email_subject',
          'label' => 'Onderwerp enquêtemail',
          'name' => 'survey_email_subject',
          'storage_name' => 'survey_email_subject',
          'type' => 'text',
        ),
        'survey_url' => 
        array (
          'canonical_name' => 'survey_url',
          'default_value' => '',
          'instructions' => 'Link naar de enquête voor deze inschrijftaak. Zonder link wordt geen enquêtemail verstuurd.',
          'key' => 'field_dienst_type_survey_url',
          'label' => 'Google Forms-link',
          'name' => 'survey_url',
          'placeholder' => 'https://docs.google.com/forms/...',
          'storage_name' => 'survey_url',
          'type' => 'url',
        ),
        'vog_required' => 
        array (
          'canonical_name' => 'vog_required',
          'default_value' => 0,
          'instructions' => 'Aanvinken als deze inschrijftaak een geldige VOG vereist.',
          'key' => 'field_dienst_type_vog_required',
          'label' => 'VOG vereist',
          'name' => 'vog_required',
          'storage_name' => 'vog_required',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
      ),
      'kind' => 'post',
    ),
    'discipline_case' => 
    array (
      'fields' => 
      array (
        'administrative_fee' => 
        array (
          'canonical_name' => 'administrative_fee',
          'instructions' => 'Administratiekosten in euro\'s',
          'key' => 'field_discipline_administrative_fee',
          'label' => 'Administratiekosten',
          'min' => 0,
          'name' => 'administrative_fee',
          'prepend' => '€',
          'required' => 0,
          'step' => 0.01,
          'storage_name' => 'administrative_fee',
          'type' => 'number',
        ),
        'away_team' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'away_team',
          'instructions' => 'Uitteam van de wedstrijd (automatisch gekoppeld via Sportlink)',
          'key' => 'field_discipline_away_team',
          'label' => 'Uitteam',
          'multiple' => 0,
          'name' => 'away_team',
          'post_type' => 
          array (
            0 => 'team',
          ),
          'required' => 0,
          'return_format' => 'id',
          'storage_name' => 'away_team',
          'type' => 'post_object',
        ),
        'charge_codes' => 
        array (
          'canonical_name' => 'charge_codes',
          'instructions' => 'Artikelnummer van de overtreding',
          'key' => 'field_discipline_charge_codes',
          'label' => 'Artikelnummer',
          'name' => 'charge_codes',
          'required' => 0,
          'storage_name' => 'charge_codes',
          'type' => 'text',
        ),
        'charge_description' => 
        array (
          'canonical_name' => 'charge_description',
          'instructions' => 'Omschrijving van de overtreding',
          'key' => 'field_discipline_charge_description',
          'label' => 'Artikelomschrijving',
          'name' => 'charge_description',
          'required' => 0,
          'rows' => 3,
          'storage_name' => 'charge_description',
          'type' => 'textarea',
        ),
        'dossier_id' => 
        array (
          'canonical_name' => 'dossier_id',
          'instructions' => 'Uniek identificatienummer uit Sportlink',
          'key' => 'field_discipline_dossier_id',
          'label' => 'Dossier ID',
          'name' => 'dossier_id',
          'required' => 1,
          'storage_name' => 'dossier_id',
          'type' => 'text',
        ),
        'home_team' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'home_team',
          'instructions' => 'Thuisteam van de wedstrijd (automatisch gekoppeld via Sportlink)',
          'key' => 'field_discipline_home_team',
          'label' => 'Thuisteam',
          'multiple' => 0,
          'name' => 'home_team',
          'post_type' => 
          array (
            0 => 'team',
          ),
          'required' => 0,
          'return_format' => 'id',
          'storage_name' => 'home_team',
          'type' => 'post_object',
        ),
        'is_charged' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'is_charged',
          'choices' => 
          array (
            '' => 'Nee',
            'rondo' => 'Ja, Rondo',
            'sportlink' => 'Ja, Sportlink',
          ),
          'default_value' => '',
          'instructions' => 'Bron van doorbelasting (Sportlink of Rondo)',
          'key' => 'field_discipline_is_charged',
          'label' => 'Doorbelast',
          'name' => 'is_charged',
          'return_format' => 'value',
          'storage_name' => 'is_charged',
          'type' => 'select',
        ),
        'match_date' => 
        array (
          'canonical_name' => 'match_date',
          'display_format' => 'd-m-Y',
          'instructions' => 'Datum van de wedstrijd/het incident',
          'key' => 'field_discipline_match_date',
          'label' => 'Wedstrijddatum',
          'name' => 'match_date',
          'required' => 0,
          'return_format' => 'Ymd',
          'storage_format' => 'Ymd',
          'storage_name' => 'match_date',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'match_description' => 
        array (
          'canonical_name' => 'match_description',
          'instructions' => 'Omschrijving van de wedstrijd (bijv. Team A - Team B)',
          'key' => 'field_discipline_match_description',
          'label' => 'Wedstrijdomschrijving',
          'name' => 'match_description',
          'required' => 0,
          'storage_name' => 'match_description',
          'type' => 'text',
        ),
        'person' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'person',
          'instructions' => 'Gekoppelde persoon (optioneel - kan later worden gekoppeld)',
          'key' => 'field_discipline_person',
          'label' => 'Persoon',
          'multiple' => 0,
          'name' => 'person',
          'post_type' => 
          array (
            0 => 'person',
          ),
          'required' => 0,
          'return_format' => 'id',
          'storage_name' => 'person',
          'type' => 'post_object',
        ),
        'processing_date' => 
        array (
          'canonical_name' => 'processing_date',
          'display_format' => 'd-m-Y',
          'instructions' => 'Datum waarop de zaak is verwerkt',
          'key' => 'field_discipline_processing_date',
          'label' => 'Verwerkingsdatum',
          'name' => 'processing_date',
          'required' => 0,
          'return_format' => 'Ymd',
          'storage_format' => 'Ymd',
          'storage_name' => 'processing_date',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'sanction_description' => 
        array (
          'canonical_name' => 'sanction_description',
          'instructions' => 'Omschrijving van de opgelegde straf',
          'key' => 'field_discipline_sanction_description',
          'label' => 'Strafbeschrijving',
          'name' => 'sanction_description',
          'required' => 0,
          'rows' => 3,
          'storage_name' => 'sanction_description',
          'type' => 'textarea',
        ),
        'team_name' => 
        array (
          'canonical_name' => 'team_name',
          'instructions' => 'Naam van het betrokken team',
          'key' => 'field_discipline_team_name',
          'label' => 'Teamnaam',
          'name' => 'team_name',
          'required' => 0,
          'storage_name' => 'team_name',
          'type' => 'text',
        ),
      ),
      'kind' => 'post',
    ),
    'person' => 
    array (
      'fields' => 
      array (
        'nmbrs_name' => array ( 'canonical_name' => 'nmbrs_name', 'key' => 'field_person_nmbrs_name', 'label' => 'Naam in Nmbrs', 'name' => 'nmbrs_name', 'storage_name' => 'nmbrs_name', 'type' => 'text' ),
        'iban' => array ( 'canonical_name' => 'iban', 'key' => 'field_person_iban', 'label' => 'IBAN', 'name' => 'iban', 'storage_name' => 'iban', 'type' => 'text' ),
        'bank_account_holder' => array ( 'canonical_name' => 'bank_account_holder', 'key' => 'field_person_bank_account_holder', 'label' => 'Naam rekeninghouder', 'name' => 'bank_account_holder', 'storage_name' => 'bank_account_holder', 'type' => 'text' ),
        '_nikki_2022_saldo' => 
        array (
          'canonical_name' => '_nikki_2022_saldo',
          'instructions' => 'Openstaand saldo 2022',
          'key' => 'field_nikki_2022_saldo',
          'label' => 'NIKKI 2022 saldo',
          'name' => '_nikki_2022_saldo',
          'storage_name' => '_nikki_2022_saldo',
          'type' => 'number',
        ),
        '_nikki_2022_status' => 
        array (
          'canonical_name' => '_nikki_2022_status',
          'instructions' => 'Betalingsstatus 2022',
          'key' => 'field_nikki_2022_status',
          'label' => 'NIKKI 2022 status',
          'name' => '_nikki_2022_status',
          'storage_name' => '_nikki_2022_status',
          'type' => 'text',
        ),
        '_nikki_2022_total' => 
        array (
          'canonical_name' => '_nikki_2022_total',
          'instructions' => 'Hoofdsom contributie 2022',
          'key' => 'field_nikki_2022_total',
          'label' => 'NIKKI 2022 totaal',
          'name' => '_nikki_2022_total',
          'storage_name' => '_nikki_2022_total',
          'type' => 'number',
        ),
        '_nikki_2023_saldo' => 
        array (
          'canonical_name' => '_nikki_2023_saldo',
          'instructions' => 'Openstaand saldo 2023',
          'key' => 'field_nikki_2023_saldo',
          'label' => 'NIKKI 2023 saldo',
          'name' => '_nikki_2023_saldo',
          'storage_name' => '_nikki_2023_saldo',
          'type' => 'number',
        ),
        '_nikki_2023_status' => 
        array (
          'canonical_name' => '_nikki_2023_status',
          'instructions' => 'Betalingsstatus 2023',
          'key' => 'field_nikki_2023_status',
          'label' => 'NIKKI 2023 status',
          'name' => '_nikki_2023_status',
          'storage_name' => '_nikki_2023_status',
          'type' => 'text',
        ),
        '_nikki_2023_total' => 
        array (
          'canonical_name' => '_nikki_2023_total',
          'instructions' => 'Hoofdsom contributie 2023',
          'key' => 'field_nikki_2023_total',
          'label' => 'NIKKI 2023 totaal',
          'name' => '_nikki_2023_total',
          'storage_name' => '_nikki_2023_total',
          'type' => 'number',
        ),
        '_nikki_2024_saldo' => 
        array (
          'canonical_name' => '_nikki_2024_saldo',
          'instructions' => 'Openstaand saldo 2024',
          'key' => 'field_nikki_2024_saldo',
          'label' => 'NIKKI 2024 saldo',
          'name' => '_nikki_2024_saldo',
          'storage_name' => '_nikki_2024_saldo',
          'type' => 'number',
        ),
        '_nikki_2024_status' => 
        array (
          'canonical_name' => '_nikki_2024_status',
          'instructions' => 'Betalingsstatus 2024',
          'key' => 'field_nikki_2024_status',
          'label' => 'NIKKI 2024 status',
          'name' => '_nikki_2024_status',
          'storage_name' => '_nikki_2024_status',
          'type' => 'text',
        ),
        '_nikki_2024_total' => 
        array (
          'canonical_name' => '_nikki_2024_total',
          'instructions' => 'Hoofdsom contributie 2024',
          'key' => 'field_nikki_2024_total',
          'label' => 'NIKKI 2024 totaal',
          'name' => '_nikki_2024_total',
          'storage_name' => '_nikki_2024_total',
          'type' => 'number',
        ),
        '_nikki_2025_saldo' => 
        array (
          'canonical_name' => '_nikki_2025_saldo',
          'instructions' => 'Openstaand saldo 2025',
          'key' => 'field_nikki_2025_saldo',
          'label' => 'NIKKI 2025 saldo',
          'name' => '_nikki_2025_saldo',
          'storage_name' => '_nikki_2025_saldo',
          'type' => 'number',
        ),
        '_nikki_2025_status' => 
        array (
          'canonical_name' => '_nikki_2025_status',
          'instructions' => 'Betalingsstatus 2025',
          'key' => 'field_nikki_2025_status',
          'label' => 'NIKKI 2025 status',
          'name' => '_nikki_2025_status',
          'storage_name' => '_nikki_2025_status',
          'type' => 'text',
        ),
        '_nikki_2025_total' => 
        array (
          'canonical_name' => '_nikki_2025_total',
          'instructions' => 'Hoofdsom contributie 2025',
          'key' => 'field_nikki_2025_total',
          'label' => 'NIKKI 2025 totaal',
          'name' => '_nikki_2025_total',
          'storage_name' => '_nikki_2025_total',
          'type' => 'number',
        ),
        'addresses' => 
        array (
          'button_label' => 'Add Address',
          'canonical_name' => 'addresses',
          'key' => 'field_addresses',
          'label' => 'Addresses',
          'layout' => 'block',
          'name' => 'addresses',
          'storage_name' => 'addresses',
          'sub_fields' => 
          array (
            'address_label' => 
            array (
              'canonical_name' => 'address_label',
              'key' => 'field_address_label',
              'label' => 'Label',
              'name' => 'address_label',
              'placeholder' => 'e.g., Home, Work',
              'storage_name' => 'address_label',
              'type' => 'text',
            ),
            'city' => 
            array (
              'canonical_name' => 'city',
              'key' => 'field_address_city',
              'label' => 'City',
              'name' => 'city',
              'storage_name' => 'city',
              'type' => 'text',
            ),
            'country' => 
            array (
              'canonical_name' => 'country',
              'default_value' => 'Nederland',
              'key' => 'field_address_country',
              'label' => 'Country',
              'name' => 'country',
              'required' => true,
              'storage_name' => 'country',
              'type' => 'text',
            ),
            'country_code' => 
            array (
              'canonical_name' => 'country_code',
              'default_value' => 'NL',
              'key' => 'field_address_country_code',
              'label' => 'Country Code',
              'maxlength' => 3,
              'name' => 'country_code',
              'placeholder' => 'e.g. NL',
              'required' => true,
              'storage_name' => 'country_code',
              'type' => 'text',
            ),
            'house_number' => 
            array (
              'canonical_name' => 'house_number',
              'key' => 'field_address_house_number',
              'label' => 'Huisnummer',
              'name' => 'house_number',
              'storage_name' => 'house_number',
              'type' => 'text',
            ),
            'house_number_addition' => 
            array (
              'canonical_name' => 'house_number_addition',
              'key' => 'field_address_house_number_addition',
              'label' => 'Toevoeging',
              'name' => 'house_number_addition',
              'storage_name' => 'house_number_addition',
              'type' => 'text',
            ),
            'postal_code' => 
            array (
              'canonical_name' => 'postal_code',
              'key' => 'field_address_postal_code',
              'label' => 'Postal code',
              'name' => 'postal_code',
              'storage_name' => 'postal_code',
              'type' => 'text',
            ),
            'state' => 
            array (
              'canonical_name' => 'state',
              'key' => 'field_address_state',
              'label' => 'State/Province',
              'name' => 'state',
              'storage_name' => 'state',
              'type' => 'text',
            ),
            'street_name' => 
            array (
              'canonical_name' => 'street_name',
              'key' => 'field_address_street_name',
              'label' => 'Straatnaam',
              'name' => 'street_name',
              'storage_name' => 'street_name',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'betaalde_vrijwilliger' => 
        array (
          'canonical_name' => 'betaalde_vrijwilliger',
          'default_value' => 0,
          'instructions' => 'Aanvinken als deze persoon een vergoeding ontvangt voor vrijwilligerswerk. Betaalde vrijwilligers zijn automatisch vrijgesteld van de vrijwilligersplicht van twee inschrijftaken.',
          'key' => 'field_betaalde_vrijwilliger',
          'label' => 'Betaalde vrijwilliger',
          'name' => 'betaalde_vrijwilliger',
          'storage_name' => 'betaalde_vrijwilliger',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'birthdate' => 
        array (
          'canonical_name' => 'birthdate',
          'display_format' => 'd F Y',
          'key' => 'field_birthdate',
          'label' => 'Birthdate',
          'name' => 'birthdate',
          'readonly' => 1,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'birthdate',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'company_name' => 
        array (
          'canonical_name' => 'company_name',
          'instructions' => 'Optioneel voor externe contacten. Bij een contact zonder persoonsnaam wordt dit de weergavenaam.',
          'key' => 'field_company_name',
          'label' => 'Bedrijfsnaam',
          'name' => 'company_name',
          'required' => 0,
          'storage_name' => 'company_name',
          'type' => 'text',
        ),
        'invoice_address' =>
        array (
          'canonical_name' => 'invoice_address',
          'key' => 'field_person_invoice_address',
          'label' => 'Factuuradres',
          'name' => 'invoice_address',
          'storage_name' => 'invoice_address',
          'type' => 'textarea',
        ),
        'invoice_attention' =>
        array (
          'canonical_name' => 'invoice_attention',
          'key' => 'field_person_invoice_attention',
          'label' => 'Factuur ter attentie van',
          'name' => 'invoice_attention',
          'storage_name' => 'invoice_attention',
          'type' => 'text',
        ),
        'datum_foto' => 
        array (
          'canonical_name' => 'datum_foto',
          'display_format' => 'Y-m-d',
          'key' => 'field_datum_foto',
          'label' => 'Datum foto',
          'name' => 'datum-foto',
          'readonly' => 1,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'datum-foto',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'datum_iva' => 
        array (
          'canonical_name' => 'datum_iva',
          'display_format' => 'd F Y',
          'instructions' => 'Datum waarop het IVA-certificaat of diploma Sociale Hygiëne is behaald. Vereist voor wie achter de bar staat.',
          'key' => 'field_datum_iva',
          'label' => 'Behaaldatum IVA / Sociale Hygiëne',
          'name' => 'datum-iva',
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'datum-iva',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'datum_overlijden' => 
        array (
          'canonical_name' => 'datum_overlijden',
          'display_format' => 'd F Y',
          'key' => 'field_datum_overlijden',
          'label' => 'Datum overlijden',
          'name' => 'datum-overlijden',
          'readonly' => 1,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'datum-overlijden',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'datum_vog' => 
        array (
          'canonical_name' => 'datum_vog',
          'display_format' => 'Y-m-d',
          'key' => 'field_datum_vog',
          'label' => 'Datum VOG',
          'name' => 'datum-vog',
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'datum-vog',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'email_1' => 
        array (
          'canonical_name' => 'email_1',
          'key' => 'field_email_1',
          'label' => 'Email',
          'name' => 'email_1',
          'placeholder' => 'naam@voorbeeld.nl',
          'storage_name' => 'email_1',
          'type' => 'text',
        ),
        'email_2' => 
        array (
          'canonical_name' => 'email_2',
          'key' => 'field_email_2',
          'label' => 'Email (2e)',
          'name' => 'email_2',
          'placeholder' => 'naam@voorbeeld.nl',
          'storage_name' => 'email_2',
          'type' => 'text',
        ),
        'financiele_blokkade' => 
        array (
          'canonical_name' => 'financiele_blokkade',
          'default_value' => 0,
          'key' => 'field_financiele_blokkade',
          'label' => 'Financiële blokkade',
          'name' => 'financiele-blokkade',
          'storage_name' => 'financiele-blokkade',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'first_name' => 
        array (
          'canonical_name' => 'first_name',
          'key' => 'field_first_name',
          'label' => 'First Name',
          'name' => 'first_name',
          'required' => 0,
          'storage_name' => 'first_name',
          'type' => 'text',
        ),
        'former_member' => 
        array (
          'canonical_name' => 'former_member',
          'default_value' => 0,
          'key' => 'field_former_member',
          'label' => 'Oud-lid',
          'message' => 'Dit lid is niet meer actief bij de club',
          'name' => 'former_member',
          'readonly' => 1,
          'storage_name' => 'former_member',
          'type' => 'true_false',
          'ui' => 1,
        ),
        'freescout_id' => 
        array (
          'canonical_name' => 'freescout_id',
          'key' => 'field_freescout_id',
          'label' => 'Freescout ID',
          'name' => 'freescout-id',
          'storage_name' => 'freescout-id',
          'type' => 'number',
        ),
        'gender' => 
        array (
          'ajax' => 0,
          'allow_null' => 1,
          'canonical_name' => 'gender',
          'choices' => 
          array (
            'female' => 'Female',
            'male' => 'Male',
            'non_binary' => 'Non-binary',
            'other' => 'Other',
            'prefer_not_to_say' => 'Prefer not to say',
          ),
          'default_value' => '',
          'key' => 'field_gender',
          'label' => 'Gender',
          'multiple' => 0,
          'name' => 'gender',
          'placeholder' => '',
          'return_format' => 'value',
          'storage_name' => 'gender',
          'type' => 'select',
          'ui' => 0,
        ),
        'huidig_vrijwilliger' => 
        array (
          'canonical_name' => 'huidig_vrijwilliger',
          'default_value' => 0,
          'key' => 'field_huidig_vrijwilliger',
          'label' => 'Huidig vrijwilliger',
          'name' => 'huidig-vrijwilliger',
          'storage_name' => 'huidig-vrijwilliger',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'infix' => 
        array (
          'canonical_name' => 'infix',
          'instructions' => 'Tussenvoegsel (e.g., van, de, van der)',
          'key' => 'field_infix',
          'label' => 'Infix',
          'name' => 'infix',
          'readonly' => 1,
          'storage_name' => 'infix',
          'type' => 'text',
        ),
        'is_sponsor' => 
        array (
          'canonical_name' => 'is_sponsor',
          'default_value' => 0,
          'instructions' => 'Actieve sponsorrol, onafhankelijk van het persoonstype.',
          'key' => 'field_is_sponsor',
          'label' => 'Sponsor',
          'name' => 'is_sponsor',
          'required' => 0,
          'storage_name' => 'is_sponsor',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'isparent' => 
        array (
          'canonical_name' => 'isparent',
          'default_value' => 0,
          'key' => 'field_isparent',
          'label' => 'isParent',
          'name' => 'isparent',
          'storage_name' => 'isparent',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'No',
          'ui_on_text' => 'Yes',
        ),
        'iva_approved' => 
        array (
          'canonical_name' => 'iva_approved',
          'default_value' => 0,
          'instructions' => 'Alleen aanvinken na controle van het IVA-certificaat of diploma Sociale Hygiëne door een admin/kantinebeheerder.',
          'key' => 'field_iva_approved',
          'label' => 'IVA / Sociale Hygiëne goedgekeurd',
          'name' => 'iva-approved',
          'storage_name' => 'iva-approved',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Niet goedgekeurd',
          'ui_on_text' => 'Goedgekeurd',
        ),
        'iva_certificaat' => 
        array (
          'canonical_name' => 'iva_certificaat',
          'instructions' => 'Upload het IVA-certificaat of diploma Sociale Hygiëne als bewijsstuk.',
          'key' => 'field_iva_certificaat',
          'label' => 'IVA / Sociale Hygiëne bewijsstuk',
          'library' => 'all',
          'mime_types' => 'pdf,jpg,jpeg,png',
          'name' => 'iva-certificaat',
          'return_format' => 'array',
          'storage_name' => 'iva-certificaat',
          'type' => 'file',
        ),
        'knvb_id' => 
        array (
          'canonical_name' => 'knvb_id',
          'key' => 'field_knvb_id',
          'label' => 'KNVB ID',
          'name' => 'knvb-id',
          'readonly' => 1,
          'storage_name' => 'knvb-id',
          'type' => 'text',
        ),
        'last_name' => 
        array (
          'canonical_name' => 'last_name',
          'key' => 'field_last_name',
          'label' => 'Last Name',
          'name' => 'last_name',
          'required' => 0,
          'storage_name' => 'last_name',
          'type' => 'text',
        ),
        'leeftijdsgroep' => 
        array (
          'canonical_name' => 'leeftijdsgroep',
          'key' => 'field_leeftijdsgroep',
          'label' => 'Leeftijdsgroep',
          'name' => 'leeftijdsgroep',
          'readonly' => 1,
          'storage_name' => 'leeftijdsgroep',
          'type' => 'text',
        ),
        'lid_sinds' => 
        array (
          'canonical_name' => 'lid_sinds',
          'display_format' => 'd F Y',
          'key' => 'field_lid_sinds',
          'label' => 'Lid sinds',
          'name' => 'lid-sinds',
          'readonly' => 1,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'lid-sinds',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'lid_tot' => 
        array (
          'canonical_name' => 'lid_tot',
          'display_format' => 'd F Y',
          'key' => 'field_lid_tot',
          'label' => 'Lid tot',
          'name' => 'lid-tot',
          'readonly' => 1,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'lid-tot',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'mobile_1' => 
        array (
          'canonical_name' => 'mobile_1',
          'key' => 'field_mobile_1',
          'label' => 'Mobiel',
          'name' => 'mobile_1',
          'placeholder' => '+31612345678',
          'storage_name' => 'mobile_1',
          'type' => 'text',
        ),
        'mobile_2' => 
        array (
          'canonical_name' => 'mobile_2',
          'key' => 'field_mobile_2',
          'label' => 'Mobiel (2e)',
          'name' => 'mobile_2',
          'placeholder' => '+31612345678',
          'storage_name' => 'mobile_2',
          'type' => 'text',
        ),
        'nickname' => 
        array (
          'canonical_name' => 'nickname',
          'key' => 'field_nickname',
          'label' => 'Nickname',
          'name' => 'nickname',
          'storage_name' => 'nickname',
          'type' => 'text',
        ),
        'nikki_contributie_status' => 
        array (
          'canonical_name' => 'nikki_contributie_status',
          'key' => 'field_nikki_contributie_status',
          'label' => 'NIKKI contributie status',
          'media_upload' => 1,
          'name' => 'nikki-contributie-status',
          'storage_name' => 'nikki-contributie-status',
          'tabs' => 'all',
          'toolbar' => 'full',
          'type' => 'wysiwyg',
        ),
        'onboarding_email_lid_sent' => 
        array (
          'canonical_name' => 'onboarding_email_lid_sent',
          'display_format' => 'd-m-Y H:i',
          'instructions' => 'Tijdstip waarop de onboarding e-mail voor nieuwe leden is verstuurd',
          'key' => 'field_onboarding_email_lid_sent',
          'label' => 'Onboarding e-mail lid verstuurd',
          'name' => 'onboarding-email-lid-sent',
          'readonly' => 1,
          'required' => 0,
          'return_format' => 'Y-m-d H:i:s',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'onboarding-email-lid-sent',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'onboarding_email_vrijwilliger_sent' => 
        array (
          'canonical_name' => 'onboarding_email_vrijwilliger_sent',
          'display_format' => 'd-m-Y H:i',
          'instructions' => 'Tijdstip waarop de onboarding e-mail voor nieuwe vrijwilligers is verstuurd',
          'key' => 'field_onboarding_email_vrijwilliger_sent',
          'label' => 'Onboarding e-mail vrijwilliger verstuurd',
          'name' => 'onboarding-email-vrijwilliger-sent',
          'readonly' => 1,
          'required' => 0,
          'return_format' => 'Y-m-d H:i:s',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'onboarding-email-vrijwilliger-sent',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'person_type' => 
        array (
          'ajax' => 0,
          'allow_null' => 0,
          'canonical_name' => 'person_type',
          'choices' => 
          array (
            'contact' => 'Contact',
            'member' => 'Lid / ouder',
          ),
          'default_value' => 'member',
          'instructions' => 'Gebruik Contact voor externe relaties. Sponsorschap wordt los van het persoonstype vastgelegd.',
          'key' => 'field_person_type',
          'label' => 'Persoonstype',
          'multiple' => 0,
          'name' => 'person_type',
          'placeholder' => '',
          'required' => 0,
          'return_format' => 'value',
          'storage_name' => 'person_type',
          'type' => 'select',
          'ui' => 0,
        ),
        'photo_gallery' => 
        array (
          'canonical_name' => 'photo_gallery',
          'key' => 'field_photo_gallery',
          'label' => 'Photo Gallery',
          'library' => 'all',
          'max' => 50,
          'min' => 0,
          'name' => 'photo_gallery',
          'preview_size' => 'medium',
          'return_format' => 'array',
          'storage_name' => 'photo_gallery',
          'type' => 'gallery',
        ),
        'pronouns' => 
        array (
          'canonical_name' => 'pronouns',
          'key' => 'field_pronouns',
          'label' => 'Pronouns',
          'name' => 'pronouns',
          'placeholder' => 'e.g., they/them, she/her, he/him',
          'storage_name' => 'pronouns',
          'type' => 'text',
        ),
        'relationships' => 
        array (
          'button_label' => 'Add Relationship',
          'canonical_name' => 'relationships',
          'key' => 'field_relationships',
          'label' => 'Relationships',
          'layout' => 'table',
          'name' => 'relationships',
          'storage_name' => 'relationships',
          'sub_fields' => 
          array (
            'person_name' => 
            array (
              'canonical_name' => 'person_name',
              'read_only' => true,
              'storage_name' => NULL,
              'type' => 'string',
            ),
            'person_thumbnail' => 
            array (
              'canonical_name' => 'person_thumbnail',
              'read_only' => true,
              'storage_name' => NULL,
              'type' => 'string',
            ),
            'related_person_id' => 
            array (
              'canonical_name' => 'related_person_id',
              'key' => 'field_related_person',
              'label' => 'Person',
              'name' => 'related_person',
              'post_type' => 
              array (
                0 => 'person',
              ),
              'return_format' => 'id',
              'storage_name' => 'related_person',
              'type' => 'post_object',
            ),
            'relationship_label' => 
            array (
              'canonical_name' => 'relationship_label',
              'key' => 'field_relationship_label',
              'label' => 'Custom Label',
              'name' => 'relationship_label',
              'placeholder' => 'e.g., Brother-in-law',
              'storage_name' => 'relationship_label',
              'type' => 'text',
            ),
            'relationship_name' => 
            array (
              'canonical_name' => 'relationship_name',
              'read_only' => true,
              'storage_name' => NULL,
              'type' => 'string',
            ),
            'relationship_slug' => 
            array (
              'canonical_name' => 'relationship_slug',
              'read_only' => true,
              'storage_name' => NULL,
              'type' => 'string',
            ),
            'relationship_type_id' => 
            array (
              'canonical_name' => 'relationship_type_id',
              'field_type' => 'select',
              'key' => 'field_relationship_type',
              'label' => 'Type',
              'name' => 'relationship_type',
              'return_format' => 'id',
              'storage_name' => 'relationship_type',
              'taxonomy' => 'relationship_type',
              'type' => 'taxonomy',
            ),
          ),
          'type' => 'repeater',
        ),
        'spelactiviteit' => 
        array (
          'canonical_name' => 'spelactiviteit',
          'key' => 'field_spelactiviteit',
          'label' => 'Spelactiviteit',
          'name' => 'spelactiviteit',
          'readonly' => 1,
          'storage_name' => 'spelactiviteit',
          'type' => 'text',
        ),
        'sponsit_contact_id' => 
        array (
          'canonical_name' => 'sponsit_contact_id',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_is_sponsor',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'instructions' => 'Stabiele bron-ID voor de Sponsit-sync.',
          'key' => 'field_sponsit_contact_id',
          'label' => 'Sponsit contact-ID',
          'name' => 'sponsit_contact_id',
          'required' => 0,
          'storage_name' => 'sponsit_contact_id',
          'type' => 'text',
        ),
        'sponsit_person_id' => 
        array (
          'canonical_name' => 'sponsit_person_id',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_is_sponsor',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'instructions' => 'Stabiele contactpersoon-ID voor de Sponsit-sync.',
          'key' => 'field_sponsit_person_id',
          'label' => 'Sponsit persoon-ID',
          'name' => 'sponsit_person_id',
          'required' => 0,
          'storage_name' => 'sponsit_person_id',
          'type' => 'text',
        ),
        'sponsor_pass_variant' => 
        array (
          'ajax' => 0,
          'allow_null' => 0,
          'canonical_name' => 'sponsor_pass_variant',
          'choices' => 
          array (
            'awc_sponsor' => $sponsor_role_labels['awc_sponsor'],
            'businessclub' => $sponsor_role_labels['businessclub'],
          ),
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_is_sponsor',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'default_value' => '',
          'instructions' => 'Kies welke witte toegangspas deze sponsor krijgt.',
          'key' => 'field_sponsor_pass_variant',
          'label' => 'Pasvariant',
          'multiple' => 0,
          'name' => 'sponsor_pass_variant',
          'placeholder' => '',
          'required' => 0,
          'return_format' => 'value',
          'storage_name' => 'sponsor_pass_variant',
          'type' => 'select',
          'ui' => 0,
        ),
        'telephone_1' => 
        array (
          'canonical_name' => 'telephone_1',
          'key' => 'field_telephone_1',
          'label' => 'Telefoon',
          'name' => 'telephone_1',
          'placeholder' => '+31201234567',
          'storage_name' => 'telephone_1',
          'type' => 'text',
        ),
        'telephone_2' => 
        array (
          'canonical_name' => 'telephone_2',
          'key' => 'field_telephone_2',
          'label' => 'Telefoon (2e)',
          'name' => 'telephone_2',
          'placeholder' => '+31201234567',
          'storage_name' => 'telephone_2',
          'type' => 'text',
        ),
        'type_lid' => 
        array (
          'canonical_name' => 'type_lid',
          'key' => 'field_type_lid',
          'label' => 'Type lid',
          'name' => 'type-lid',
          'readonly' => 1,
          'storage_name' => 'type-lid',
          'type' => 'text',
        ),
        'vergoeding_reden' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'vergoeding_reden',
          'choices' => 
          array (
            'anders' => 'Anders',
            'kantinebeheerder' => 'Kantinebeheerder',
            'knvb-trainer' => 'KNVB-norm trainer (loonadministratie)',
            'weekend-inwerk' => 'Weekend-inwerk (tijdelijk)',
          ),
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_betaalde_vrijwilliger',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'default_value' => '',
          'instructions' => 'Reden waarom deze persoon een vergoeding ontvangt.',
          'key' => 'field_vergoeding_reden',
          'label' => 'Reden vergoeding',
          'multiple' => 0,
          'name' => 'vergoeding_reden',
          'return_format' => 'value',
          'storage_name' => 'vergoeding_reden',
          'type' => 'select',
          'ui' => 0,
        ),
        'vergoeding_tot' => 
        array (
          'canonical_name' => 'vergoeding_tot',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_betaalde_vrijwilliger',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'display_format' => 'd F Y',
          'instructions' => 'Optioneel. Leeg laten voor doorlopende vergoeding. Vooral relevant voor weekend-inwerk.',
          'key' => 'field_vergoeding_tot',
          'label' => 'Vergoeding loopt tot',
          'name' => 'vergoeding_tot',
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'vergoeding_tot',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'vog_email_sent_date' => 
        array (
          'backend' => 'meta',
          'canonical_name' => 'vog_email_sent_date',
          'label' => 'vog_email_sent_date',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'vog_email_sent_date',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'vog_justis_submitted_date' => 
        array (
          'backend' => 'meta',
          'canonical_name' => 'vog_justis_submitted_date',
          'label' => 'vog_justis_submitted_date',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'vog_justis_submitted_date',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'vog_reminder_sent_date' => 
        array (
          'backend' => 'meta',
          'canonical_name' => 'vog_reminder_sent_date',
          'label' => 'vog_reminder_sent_date',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'vog_reminder_sent_date',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'volunteer_duty_credits' =>
        array (
          'canonical_name' => 'volunteer_duty_credits',
          'storage_name' => 'volunteer_duty_credits',
          'label' => 'Toegekende diensttegoeden',
          'type' => 'repeater',
          'read_only' => true,
          'sub_fields' =>
          array (
            'date' =>
            array (
              'canonical_name' => 'date',
              'storage_name' => 'date',
              'type' => 'date_picker',
              'required' => true,
              'storage_format' => 'Ymd',
              'wire_format' => 'Y-m-d',
            ),
            'reason' =>
            array (
              'canonical_name' => 'reason',
              'storage_name' => 'reason',
              'type' => 'textarea',
              'required' => true,
            ),
            'reference' =>
            array (
              'canonical_name' => 'reference',
              'storage_name' => 'reference',
              'type' => 'text',
              'required' => true,
            ),
            'recorded_at' =>
            array (
              'canonical_name' => 'recorded_at',
              'storage_name' => 'recorded_at',
              'type' => 'date_time_picker',
              'required' => true,
              'storage_format' => 'Y-m-d H:i:s',
              'wire_format' => 'Y-m-d\\TH:i:sP',
              'timezone' => 'site',
            ),
            'recorded_by' =>
            array (
              'canonical_name' => 'recorded_by',
              'storage_name' => 'recorded_by',
              'type' => 'number',
              'required' => true,
              'min' => 1,
            ),
          ),
        ),
        'planner_excluded' =>
        array (
          'canonical_name' => 'planner_excluded',
          'storage_name' => 'planner_excluded',
          'label' => 'Uitgesloten van automatische indeling',
          'type' => 'true_false',
          'default_value' => 0,
          'read_only' => true,
        ),
        'planner_exclusion_reason' =>
        array (
          'canonical_name' => 'planner_exclusion_reason',
          'storage_name' => 'planner_exclusion_reason',
          'label' => 'Reden uitsluiting',
          'type' => 'textarea',
          'read_only' => true,
        ),
        'planner_excluded_since' =>
        array (
          'canonical_name' => 'planner_excluded_since',
          'storage_name' => 'planner_excluded_since',
          'label' => 'Toegevoegd aan uitsluitlijst',
          'type' => 'date_time_picker',
          'storage_format' => 'Y-m-d H:i:s',
          'wire_format' => 'Y-m-d\\TH:i:sP',
          'timezone' => 'site',
          'read_only' => true,
        ),
        'vrijgesteld_handmatig' => 
        array (
          'canonical_name' => 'vrijgesteld_handmatig',
          'default_value' => 0,
          'instructions' => 'Aanvinken voor personen die niet automatisch onder een vrijstelling vallen maar wel vrijgesteld moeten worden van de vrijwilligersplicht van twee inschrijftaken (bv. ereleden, langdurig zieken).',
          'key' => 'field_vrijgesteld_handmatig',
          'label' => 'Handmatig vrijgesteld',
          'name' => 'vrijgesteld_handmatig',
          'storage_name' => 'vrijgesteld_handmatig',
          'type' => 'true_false',
          'ui' => 1,
          'ui_off_text' => 'Nee',
          'ui_on_text' => 'Ja',
        ),
        'vrijstelling_reden' => 
        array (
          'canonical_name' => 'vrijstelling_reden',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_vrijgesteld_handmatig',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'instructions' => 'Korte toelichting voor de vrijstelling. Zichtbaar voor admins.',
          'key' => 'field_vrijstelling_reden',
          'label' => 'Reden vrijstelling',
          'name' => 'vrijstelling_reden',
          'new_lines' => '',
          'rows' => 2,
          'storage_name' => 'vrijstelling_reden',
          'type' => 'textarea',
        ),
        'vrijstelling_seizoen' => 
        array (
          'canonical_name' => 'vrijstelling_seizoen',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_vrijgesteld_handmatig',
                'operator' => '==',
                'value' => '1',
              ),
            ),
          ),
          'instructions' => 'Specifiek seizoen waarvoor de vrijstelling geldt (bv. 2026-2027). Leeg laten voor doorlopende vrijstelling.',
          'key' => 'field_vrijstelling_seizoen',
          'label' => 'Geldig voor seizoen',
          'maxlength' => 9,
          'name' => 'vrijstelling_seizoen',
          'placeholder' => '2026-2027',
          'storage_name' => 'vrijstelling_seizoen',
          'type' => 'text',
        ),
        'vrijwilliger_sinds' => 
        array (
          'canonical_name' => 'vrijwilliger_sinds',
          'display_format' => 'd F Y',
          'key' => 'field_vrijwilliger_sinds',
          'label' => 'Vrijwilliger sinds',
          'name' => 'vrijwilliger-sinds',
          'readonly' => 1,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'vrijwilliger-sinds',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'wacht_op_overschrijving' => 
        array (
          'canonical_name' => 'wacht_op_overschrijving',
          'default_value' => 0,
          'key' => 'field_wacht_op_overschrijving',
          'label' => 'Wacht op overschrijving',
          'message' => 'Dit lid komt van een andere club en moet nog worden overgeschreven',
          'name' => 'wacht_op_overschrijving',
          'readonly' => 1,
          'storage_name' => 'wacht_op_overschrijving',
          'type' => 'true_false',
          'ui' => 1,
        ),
        'work_history' => 
        array (
          'button_label' => 'Add Position',
          'canonical_name' => 'work_history',
          'key' => 'field_work_history',
          'label' => 'Team History',
          'layout' => 'block',
          'name' => 'work_history',
          'storage_name' => 'work_history',
          'sub_fields' => 
          array (
            'description' => 
            array (
              'canonical_name' => 'description',
              'key' => 'field_work_description',
              'label' => 'Description',
              'name' => 'description',
              'rows' => 3,
              'storage_name' => 'description',
              'type' => 'textarea',
            ),
            'end_date' => 
            array (
              'canonical_name' => 'end_date',
              'display_format' => 'F Y',
              'key' => 'field_work_end_date',
              'label' => 'End Date',
              'name' => 'end_date',
              'return_format' => 'Y-m-d',
              'storage_format' => 'Ymd',
              'storage_name' => 'end_date',
              'timezone' => 'date_only',
              'type' => 'date_picker',
              'wire_format' => 'Y-m-d',
            ),
            'entity_type' => 
            array (
              'canonical_name' => 'entity_type',
              'key' => 'field_work_entity_type',
              'label' => 'Entity Type',
              'name' => 'entity_type',
              'readonly' => 1,
              'storage_name' => 'entity_type',
              'type' => 'text',
            ),
            'is_current' => 
            array (
              'canonical_name' => 'is_current',
              'key' => 'field_work_is_current',
              'label' => 'Current Position',
              'message' => 'Currently works here',
              'name' => 'is_current',
              'storage_name' => 'is_current',
              'type' => 'true_false',
              'ui' => 1,
            ),
            'job_title' => 
            array (
              'canonical_name' => 'job_title',
              'key' => 'field_work_job_title',
              'label' => 'Job Title',
              'name' => 'job_title',
              'storage_name' => 'job_title',
              'type' => 'text',
            ),
            'start_date' => 
            array (
              'canonical_name' => 'start_date',
              'display_format' => 'F Y',
              'key' => 'field_work_start_date',
              'label' => 'Start Date',
              'name' => 'start_date',
              'return_format' => 'Y-m-d',
              'storage_format' => 'Ymd',
              'storage_name' => 'start_date',
              'timezone' => 'date_only',
              'type' => 'date_picker',
              'wire_format' => 'Y-m-d',
            ),
            'team_id' => 
            array (
              'allow_null' => 1,
              'canonical_name' => 'team_id',
              'key' => 'field_work_company',
              'label' => 'Team / Commissie',
              'name' => 'team',
              'post_type' => 
              array (
                0 => 'team',
                1 => 'commissie',
              ),
              'return_format' => 'id',
              'storage_name' => 'team',
              'type' => 'post_object',
            ),
            'team_name_text' => 
            array (
              'canonical_name' => 'team_name_text',
              'conditional_logic' => 
              array (
                0 => 
                array (
                  0 => 
                  array (
                    'field' => 'field_work_company',
                    'operator' => '==empty',
                  ),
                ),
              ),
              'instructions' => 'Free-text team name for historical Sportlink teams that don\'t exist in Rondo Club as posts (e.g. "Zaterdag E5 (seizoen 2014/\'15)"). Only used when Team / Commissie is empty.',
              'key' => 'field_work_team_name_text',
              'label' => 'Team name (historical)',
              'name' => 'team_name_text',
              'storage_name' => 'team_name_text',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
      ),
      'kind' => 'post',
    ),
    'relationship_type' => 
    array (
      'fields' => 
      array (
        'inverse_relationship_type' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'inverse_relationship_type',
          'field_type' => 'select',
          'instructions' => 'Select the inverse relationship type. For example, if this is \'Parent\', select \'Child\'. If this is \'Sibling\', select \'Sibling\' (same type). Leave empty if this relationship type has no inverse.',
          'key' => 'field_inverse_relationship_type',
          'label' => 'Inverse Relationship Type',
          'multiple' => 0,
          'name' => 'inverse_relationship_type',
          'required' => 0,
          'return_format' => 'id',
          'storage_name' => 'inverse_relationship_type',
          'taxonomy' => 'relationship_type',
          'type' => 'taxonomy',
        ),
      ),
      'kind' => 'term',
    ),
    'rondo_access_event' =>
    array (
      'fields' =>
      array (
        'away_team' =>
        array (
          'canonical_name' => 'away_team',
          'key' => 'field_access_event_away_team',
          'label' => 'Uitteam',
          'name' => 'away_team',
          'storage_name' => 'away_team',
          'type' => 'text',
        ),
        'cancelled' =>
        array (
          'canonical_name' => 'cancelled',
          'default_value' => 0,
          'key' => 'field_access_event_cancelled',
          'label' => 'Afgelast',
          'name' => 'cancelled',
          'storage_name' => 'cancelled',
          'type' => 'true_false',
        ),
        'home_team' =>
        array (
          'canonical_name' => 'home_team',
          'key' => 'field_access_event_home_team',
          'label' => 'Thuisteam',
          'name' => 'home_team',
          'storage_name' => 'home_team',
          'type' => 'text',
        ),
        'location' =>
        array (
          'canonical_name' => 'location',
          'key' => 'field_access_event_location',
          'label' => 'Locatie',
          'name' => 'location',
          'storage_name' => 'location',
          'type' => 'text',
        ),
        'pitch' =>
        array (
          'canonical_name' => 'pitch',
          'key' => 'field_access_event_pitch',
          'label' => 'Veld',
          'name' => 'pitch',
          'storage_name' => 'pitch',
          'type' => 'text',
        ),
        'source_id' =>
        array (
          'canonical_name' => 'source_id',
          'key' => 'field_access_event_source_id',
          'label' => 'Sportlink wedstrijdcode',
          'name' => 'source_id',
          'storage_name' => 'source_id',
          'type' => 'text',
        ),
        'sportlink_status' =>
        array (
          'canonical_name' => 'sportlink_status',
          'key' => 'field_access_event_sportlink_status',
          'label' => 'Sportlink-status',
          'name' => 'sportlink_status',
          'storage_name' => 'sportlink_status',
          'type' => 'text',
        ),
        'starts_at' =>
        array (
          'canonical_name' => 'starts_at',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_access_event_starts_at',
          'label' => 'Aanvang',
          'name' => 'starts_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'starts_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_admission' =>
    array (
      'fields' =>
      array (
        'event_id' =>
        array (
          'allow_null' => 0,
          'canonical_name' => 'event_id',
          'key' => 'field_admission_event_id',
          'label' => 'Toegangsevenement',
          'name' => 'event_id',
          'post_type' =>
          array (
            0 => 'rondo_access_event',
          ),
          'return_format' => 'id',
          'storage_name' => 'event_id',
          'type' => 'post_object',
        ),
		'guest_name' =>
		array (
		  'canonical_name' => 'guest_name',
		  'key' => 'field_admission_guest_name',
		  'label' => 'Gastnaam',
		  'name' => 'guest_name',
		  'storage_name' => 'guest_name',
		  'type' => 'text',
		),
		'guest_pass_id' =>
		array (
		  'allow_null' => 1,
		  'canonical_name' => 'guest_pass_id',
		  'key' => 'field_admission_guest_pass_id',
		  'label' => 'Gastpas',
		  'name' => 'guest_pass_id',
		  'post_type' =>
		  array (
			0 => 'rondo_guest_pass',
		  ),
		  'return_format' => 'id',
		  'storage_name' => 'guest_pass_id',
		  'type' => 'post_object',
		),
		'guest_slot' =>
		array (
		  'canonical_name' => 'guest_slot',
		  'key' => 'field_admission_guest_slot',
		  'label' => 'Gastslot',
		  'max' => 2,
		  'min' => 1,
		  'name' => 'guest_slot',
		  'storage_name' => 'guest_slot',
		  'type' => 'number',
		),
		'host_person_id' =>
		array (
		  'allow_null' => 1,
		  'canonical_name' => 'host_person_id',
		  'key' => 'field_admission_host_person_id',
		  'label' => 'Gast van',
		  'name' => 'host_person_id',
		  'post_type' =>
		  array (
			0 => 'person',
		  ),
		  'return_format' => 'id',
		  'storage_name' => 'host_person_id',
		  'type' => 'post_object',
		),
        'pass_type' =>
        array (
          'canonical_name' => 'pass_type',
          'choices' =>
          array (
            'awc_sponsor' => $sponsor_role_labels['awc_sponsor'],
            'bondslid' => 'Bondslid',
            'businessclub' => $sponsor_role_labels['businessclub'],
			'guest' => 'Gast',
            'verenigingslid' => 'Verenigingslid',
          ),
          'key' => 'field_admission_pass_type',
          'label' => 'Pastype',
          'name' => 'pass_type',
          'storage_name' => 'pass_type',
          'type' => 'select',
        ),
        'scanned_at' =>
        array (
          'canonical_name' => 'scanned_at',
          'display_format' => 'd-m-Y H:i:s',
          'key' => 'field_admission_scanned_at',
          'label' => 'Gescand op',
          'name' => 'scanned_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'scanned_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
      ),
      'kind' => 'post',
    ),
	'rondo_guest_pass' =>
	array (
	  'fields' =>
	  array (
		'claimed_at' =>
		array (
		  'canonical_name' => 'claimed_at',
		  'display_format' => 'd-m-Y H:i:s',
		  'key' => 'field_guest_pass_claimed_at',
		  'label' => 'Geregistreerd op',
		  'name' => 'claimed_at',
		  'storage_format' => 'Y-m-d H:i:s',
		  'storage_name' => 'claimed_at',
		  'timezone' => 'site',
		  'type' => 'date_time_picker',
		  'wire_format' => 'Y-m-d\\TH:i:sP',
		),
		'guest_name' =>
		array (
		  'canonical_name' => 'guest_name',
		  'key' => 'field_guest_pass_guest_name',
		  'label' => 'Naam gast',
		  'name' => 'guest_name',
		  'storage_name' => 'guest_name',
		  'type' => 'text',
		),
		'host_person_id' =>
		array (
		  'allow_null' => 0,
		  'canonical_name' => 'host_person_id',
		  'key' => 'field_guest_pass_host_person_id',
		  'label' => 'Gastheer',
		  'name' => 'host_person_id',
		  'post_type' =>
		  array (
			0 => 'person',
		  ),
		  'return_format' => 'id',
		  'storage_name' => 'host_person_id',
		  'type' => 'post_object',
		),
		'sponsor_id' =>
		array (
		  'allow_null' => 1,
		  'canonical_name' => 'sponsor_id',
		  'key' => 'field_guest_pass_sponsor_id',
		  'label' => 'Businessclubbedrijf',
		  'name' => 'sponsor_id',
		  'post_type' => array ( 'rondo_sponsor' ),
		  'return_format' => 'id',
		  'storage_name' => 'sponsor_id',
		  'type' => 'post_object',
		),
		'pass_version' =>
		array (
		  'canonical_name' => 'pass_version',
		  'default_value' => 1,
		  'key' => 'field_guest_pass_version',
		  'label' => 'Pasversie',
		  'min' => 1,
		  'name' => 'pass_version',
		  'storage_name' => 'pass_version',
		  'type' => 'number',
		),
		'slot_number' =>
		array (
		  'canonical_name' => 'slot_number',
		  'key' => 'field_guest_pass_slot_number',
		  'label' => 'Gastslot',
		  'max' => 2,
		  'min' => 1,
		  'name' => 'slot_number',
		  'storage_name' => 'slot_number',
		  'type' => 'number',
		),
		'pass_status' =>
		array (
		  'canonical_name' => 'pass_status',
		  'choices' =>
		  array (
			'active' => 'Actief',
			'unclaimed' => 'Nog niet geregistreerd',
		  ),
		  'default_value' => 'unclaimed',
		  'key' => 'field_guest_pass_status',
		  'label' => 'Status',
		  'name' => 'pass_status',
		  'storage_name' => 'pass_status',
		  'type' => 'select',
		),
	  ),
	  'kind' => 'post',
	),
    'rondo_display' =>
    array (
      'fields' =>
      array (
        'cec_enabled' =>
        array (
          'canonical_name' => 'cec_enabled',
          'default_value' => 1,
          'key' => 'field_display_cec_enabled',
          'label' => 'HDMI-CEC ingeschakeld',
          'name' => 'cec_enabled',
          'storage_name' => 'cec_enabled',
          'type' => 'true_false',
        ),
        'presentation_enabled' =>
        array (
          'canonical_name' => 'presentation_enabled',
          'default_value' => 0,
          'key' => 'field_display_presentation_enabled',
          'label' => 'Browserpresentaties ingeschakeld',
          'name' => 'presentation_enabled',
          'storage_name' => 'presentation_enabled',
          'type' => 'true_false',
        ),
        'device_id' =>
        array (
          'canonical_name' => 'device_id',
          'key' => 'field_display_device_id',
          'label' => 'Device ID',
          'name' => 'device_id',
          'read_only' => 1,
          'storage_name' => 'device_id',
          'type' => 'text',
        ),
        'device_secret_hash' =>
        array (
          'canonical_name' => 'device_secret_hash',
          'key' => 'field_display_device_secret_hash',
          'label' => 'Device secret hash',
          'name' => 'device_secret_hash',
          'read_only' => 1,
          'storage_name' => 'device_secret_hash',
          'type' => 'text',
        ),
        'display_timezone' =>
        array (
          'canonical_name' => 'display_timezone',
          'default_value' => 'Europe/Amsterdam',
          'key' => 'field_display_timezone',
          'label' => 'Tijdzone',
          'name' => 'display_timezone',
          'storage_name' => 'display_timezone',
          'type' => 'text',
        ),
        'last_error' =>
        array (
          'canonical_name' => 'last_error',
          'key' => 'field_display_last_error',
          'label' => 'Laatste fout',
          'name' => 'last_error',
          'read_only' => 1,
          'storage_name' => 'last_error',
          'type' => 'text',
        ),
        'last_playback_state' =>
        array (
          'canonical_name' => 'last_playback_state',
          'key' => 'field_display_last_playback_state',
          'label' => 'Afspeelstatus',
          'name' => 'last_playback_state',
          'read_only' => 1,
          'storage_name' => 'last_playback_state',
          'type' => 'text',
        ),
        'last_seen_at' =>
        array (
          'canonical_name' => 'last_seen_at',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_display_last_seen_at',
          'label' => 'Laatst gezien',
          'name' => 'last_seen_at',
          'read_only' => 1,
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'last_seen_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'location' =>
        array (
          'canonical_name' => 'location',
          'key' => 'field_display_location',
          'label' => 'Locatie',
          'name' => 'location',
          'storage_name' => 'location',
          'type' => 'text',
        ),
        'paired_at' =>
        array (
          'canonical_name' => 'paired_at',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_display_paired_at',
          'label' => 'Gekoppeld op',
          'name' => 'paired_at',
          'read_only' => 1,
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'paired_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'pairing_status' =>
        array (
          'canonical_name' => 'pairing_status',
          'choices' =>
          array (
            'approved' => 'Goedgekeurd',
            'paired' => 'Gekoppeld',
            'revoked' => 'Ingetrokken',
          ),
          'default_value' => 'approved',
          'key' => 'field_display_pairing_status',
          'label' => 'Koppelstatus',
          'name' => 'pairing_status',
          'read_only' => 1,
          'storage_name' => 'pairing_status',
          'type' => 'select',
        ),
        'pending_command' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'pending_command',
          'choices' =>
          array (
            'cec_detect' => 'CEC testen',
            'reload' => 'Scherm herladen',
            'restart_browser' => 'Browser herstarten',
            'reboot' => 'Player herstarten',
            'shutdown' => 'Player uitzetten',
            'sleep_tv' => 'TV in standby',
            'wake_tv' => 'TV inschakelen',
          ),
          'key' => 'field_display_pending_command',
          'label' => 'Wachtend commando',
          'name' => 'pending_command',
          'read_only' => 1,
          'storage_name' => 'pending_command',
          'type' => 'select',
        ),
        'pending_command_id' =>
        array (
          'canonical_name' => 'pending_command_id',
          'key' => 'field_display_pending_command_id',
          'label' => 'Commando ID',
          'name' => 'pending_command_id',
          'read_only' => 1,
          'storage_name' => 'pending_command_id',
          'type' => 'text',
        ),
        'pending_command_issued_at' =>
        array (
          'canonical_name' => 'pending_command_issued_at',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_display_pending_command_issued_at',
          'label' => 'Commando uitgegeven op',
          'name' => 'pending_command_issued_at',
          'read_only' => 1,
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'pending_command_issued_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'pilot_message' =>
        array (
          'canonical_name' => 'pilot_message',
          'default_value' => 'Rondo Player is verbonden',
          'key' => 'field_display_pilot_message',
          'label' => 'Pilotmelding',
          'name' => 'pilot_message',
          'storage_name' => 'pilot_message',
          'type' => 'text',
        ),
        'player_version' =>
        array (
          'canonical_name' => 'player_version',
          'key' => 'field_display_player_version',
          'label' => 'Player-versie',
          'name' => 'player_version',
          'read_only' => 1,
          'storage_name' => 'player_version',
          'type' => 'text',
        ),
        'assigned_playlist_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'assigned_playlist_id',
          'key' => 'field_display_assigned_playlist',
          'label' => 'Playlist',
          'name' => 'assigned_playlist_id',
          'post_type' =>
          array (
            0 => 'rondo_signage_list',
          ),
          'return_format' => 'id',
          'storage_name' => 'assigned_playlist_id',
          'type' => 'post_object',
        ),
        'sleep_time' =>
        array (
          'canonical_name' => 'sleep_time',
          'default_value' => '23:00',
          'display_format' => 'H:i',
          'key' => 'field_display_sleep_time',
          'label' => 'TV uit',
          'name' => 'sleep_time',
          'storage_format' => 'H:i:s',
          'storage_name' => 'sleep_time',
          'type' => 'time_picker',
          'wire_format' => 'H:i',
        ),
        'update_channel' =>
        array (
          'canonical_name' => 'update_channel',
          'choices' =>
          array (
            'beta' => 'Beta',
            'off' => 'Uit',
            'stable' => 'Stabiel',
          ),
          'default_value' => 'stable',
          'key' => 'field_display_update_channel',
          'label' => 'Updatekanaal',
          'name' => 'update_channel',
          'storage_name' => 'update_channel',
          'type' => 'select',
        ),
        'wake_time' =>
        array (
          'canonical_name' => 'wake_time',
          'default_value' => '08:00',
          'display_format' => 'H:i',
          'key' => 'field_display_wake_time',
          'label' => 'TV aan',
          'name' => 'wake_time',
          'storage_format' => 'H:i:s',
          'storage_name' => 'wake_time',
          'type' => 'time_picker',
          'wire_format' => 'H:i',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_signage_item' =>
    array (
      'fields' =>
      array (
        'accent_color' =>
        array (
          'canonical_name' => 'accent_color',
          'default_value' => '#22d3ee',
          'key' => 'field_signage_item_accent_color',
          'label' => 'Accentkleur',
          'name' => 'accent_color',
          'storage_name' => 'accent_color',
          'type' => 'color_picker',
        ),
        'background_color' =>
        array (
          'canonical_name' => 'background_color',
          'default_value' => '#0f172a',
          'key' => 'field_signage_item_background_color',
          'label' => 'Achtergrondkleur',
          'name' => 'background_color',
          'storage_name' => 'background_color',
          'type' => 'color_picker',
        ),
        'body' =>
        array (
          'canonical_name' => 'body',
          'key' => 'field_signage_item_body',
          'label' => 'Tekst',
          'name' => 'body',
          'storage_name' => 'body',
          'type' => 'textarea',
        ),
        'content_type' =>
        array (
          'canonical_name' => 'content_type',
          'choices' =>
          array (
            'announcement' => 'Clubbericht',
            'cancellations' => 'Afgelastingen',
            'fallback' => 'Welkomstscherm',
            'image' => 'Afbeelding',
            'matches' => 'Wedstrijden, velden en kleedkamers',
            'results' => 'Uitslagen',
            'rooms' => 'Wedstrijden, velden en kleedkamers',
            'sponsor' => 'Sponsor',
            'video' => 'Video',
          ),
          'default_value' => 'announcement',
          'key' => 'field_signage_item_content_type',
          'label' => 'Type',
          'name' => 'content_type',
          'storage_name' => 'content_type',
          'type' => 'select',
        ),
        'cta_text' =>
        array (
          'canonical_name' => 'cta_text',
          'key' => 'field_signage_item_cta_text',
          'label' => 'Onderschrift',
          'name' => 'cta_text',
          'storage_name' => 'cta_text',
          'type' => 'text',
        ),
        'duration_seconds' =>
        array (
          'canonical_name' => 'duration_seconds',
          'default_value' => 12,
          'key' => 'field_signage_item_duration',
          'label' => 'Duur in seconden',
          'max' => 120,
          'min' => 5,
          'name' => 'duration_seconds',
          'storage_name' => 'duration_seconds',
          'type' => 'number',
        ),
        'enabled' =>
        array (
          'canonical_name' => 'enabled',
          'default_value' => 1,
          'key' => 'field_signage_item_enabled',
          'label' => 'Actief',
          'name' => 'enabled',
          'storage_name' => 'enabled',
          'type' => 'true_false',
        ),
        'is_override' =>
        array (
          'canonical_name' => 'is_override',
          'default_value' => 0,
          'key' => 'field_signage_item_is_override',
          'label' => 'Tijdelijke overname',
          'name' => 'is_override',
          'storage_name' => 'is_override',
          'type' => 'true_false',
        ),
        'media_attachment_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'media_attachment_id',
          'key' => 'field_signage_item_media_attachment',
          'label' => 'Media',
          'name' => 'media_attachment_id',
          'post_type' =>
          array (
            0 => 'attachment',
          ),
          'return_format' => 'id',
          'storage_name' => 'media_attachment_id',
          'type' => 'post_object',
        ),
        'override_display_ids' =>
        array (
          'canonical_name' => 'override_display_ids',
          'key' => 'field_signage_item_override_displays',
          'label' => 'Overnemen op schermen',
          'name' => 'override_display_ids',
          'post_type' =>
          array (
            0 => 'rondo_display',
          ),
          'return_format' => 'id',
          'storage_name' => 'override_display_ids',
          'type' => 'relationship',
        ),
        'priority' =>
        array (
          'canonical_name' => 'priority',
          'default_value' => 0,
          'key' => 'field_signage_item_priority',
          'label' => 'Prioriteit',
          'max' => 100,
          'min' => 0,
          'name' => 'priority',
          'storage_name' => 'priority',
          'type' => 'number',
        ),
        'sponsor_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'sponsor_id',
          'key' => 'field_signage_item_sponsor_company',
		  'label' => 'Sponsor',
          'name' => 'sponsor_id',
          'post_type' =>
          array (
            0 => 'rondo_sponsor',
          ),
          'return_format' => 'id',
          'storage_name' => 'sponsor_id',
          'type' => 'post_object',
        ),
        'sponsor_person_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'sponsor_person_id',
          'key' => 'field_signage_item_sponsor',
          'label' => 'Sponsor',
          'name' => 'sponsor_person_id',
          'post_type' =>
          array (
            0 => 'person',
          ),
          'return_format' => 'id',
          'storage_name' => 'sponsor_person_id',
          'type' => 'post_object',
        ),
        'text_color' =>
        array (
          'canonical_name' => 'text_color',
          'default_value' => '#ffffff',
          'key' => 'field_signage_item_text_color',
          'label' => 'Tekstkleur',
          'name' => 'text_color',
          'storage_name' => 'text_color',
          'type' => 'color_picker',
        ),
        'use_club_colors' =>
        array (
          'canonical_name' => 'use_club_colors',
          'default_value' => 1,
          'instructions' => 'Gebruik standaard het clublogo en de centraal ingestelde clubkleuren.',
          'key' => 'field_signage_item_use_club_colors',
          'label' => 'Clubkleuren gebruiken',
          'name' => 'use_club_colors',
          'storage_name' => 'use_club_colors',
          'type' => 'true_false',
          'ui' => 1,
        ),
        'valid_from' =>
        array (
          'canonical_name' => 'valid_from',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_signage_item_valid_from',
          'label' => 'Geldig vanaf',
          'name' => 'valid_from',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'valid_from',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'valid_until' =>
        array (
          'canonical_name' => 'valid_until',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_signage_item_valid_until',
          'label' => 'Geldig tot',
          'name' => 'valid_until',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'valid_until',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_signage_list' =>
    array (
      'fields' =>
      array (
        'days_of_week' =>
        array (
          'canonical_name' => 'days_of_week',
          'choices' =>
          array (
            'mon' => 'Maandag',
            'tue' => 'Dinsdag',
            'wed' => 'Woensdag',
            'thu' => 'Donderdag',
            'fri' => 'Vrijdag',
            'sat' => 'Zaterdag',
            'sun' => 'Zondag',
          ),
          'key' => 'field_signage_playlist_days',
          'label' => 'Dagen',
          'multiple' => 1,
          'name' => 'days_of_week',
          'storage_name' => 'days_of_week',
          'type' => 'select',
        ),
        'enabled' =>
        array (
          'canonical_name' => 'enabled',
          'default_value' => 1,
          'key' => 'field_signage_playlist_enabled',
          'label' => 'Actief',
          'name' => 'enabled',
          'storage_name' => 'enabled',
          'type' => 'true_false',
        ),
        'end_time' =>
        array (
          'canonical_name' => 'end_time',
          'display_format' => 'H:i',
          'key' => 'field_signage_playlist_end_time',
          'label' => 'Tot tijd',
          'name' => 'end_time',
          'storage_format' => 'H:i:s',
          'storage_name' => 'end_time',
          'type' => 'time_picker',
          'wire_format' => 'H:i',
        ),
        'fallback_item_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'fallback_item_id',
          'key' => 'field_signage_playlist_fallback',
          'label' => 'Fallback-item',
          'name' => 'fallback_item_id',
          'post_type' =>
          array (
            0 => 'rondo_signage_item',
          ),
          'return_format' => 'id',
          'storage_name' => 'fallback_item_id',
          'type' => 'post_object',
        ),
        'items' =>
        array (
          'button_label' => 'Item toevoegen',
          'canonical_name' => 'items',
          'key' => 'field_signage_playlist_items',
          'label' => 'Items',
          'layout' => 'table',
          'name' => 'items',
          'storage_name' => 'items',
          'sub_fields' =>
          array (
            'duration_seconds' =>
            array (
              'canonical_name' => 'duration_seconds',
              'default_value' => 0,
              'key' => 'field_signage_playlist_item_duration',
              'label' => 'Duur',
              'min' => 0,
              'name' => 'duration_seconds',
              'storage_name' => 'duration_seconds',
              'type' => 'number',
            ),
            'item_id' =>
            array (
              'canonical_name' => 'item_id',
              'key' => 'field_signage_playlist_item_id',
              'label' => 'Item',
              'name' => 'item_id',
              'post_type' =>
              array (
                0 => 'rondo_signage_item',
              ),
              'return_format' => 'id',
              'storage_name' => 'item_id',
              'type' => 'post_object',
            ),
            'weight' =>
            array (
              'canonical_name' => 'weight',
              'default_value' => 1,
              'key' => 'field_signage_playlist_item_weight',
              'label' => 'Gewicht',
              'max' => 10,
              'min' => 1,
              'name' => 'weight',
              'storage_name' => 'weight',
              'type' => 'number',
            ),
          ),
          'type' => 'repeater',
        ),
        'start_time' =>
        array (
          'canonical_name' => 'start_time',
          'display_format' => 'H:i',
          'key' => 'field_signage_playlist_start_time',
          'label' => 'Vanaf tijd',
          'name' => 'start_time',
          'storage_format' => 'H:i:s',
          'storage_name' => 'start_time',
          'type' => 'time_picker',
          'wire_format' => 'H:i',
        ),
        'valid_from' =>
        array (
          'canonical_name' => 'valid_from',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_signage_playlist_valid_from',
          'label' => 'Geldig vanaf',
          'name' => 'valid_from',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'valid_from',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'valid_until' =>
        array (
          'canonical_name' => 'valid_until',
          'display_format' => 'd-m-Y H:i',
          'key' => 'field_signage_playlist_valid_until',
          'label' => 'Geldig tot',
          'name' => 'valid_until',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'valid_until',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_feedback' => 
    array (
      'fields' => 
      array (
        'actual_behavior' => 
        array (
          'canonical_name' => 'actual_behavior',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_feedback_type',
                'operator' => '==',
                'value' => 'bug',
              ),
            ),
          ),
          'instructions' => 'What actually happened?',
          'key' => 'field_feedback_actual_behavior',
          'label' => 'Actual Behavior',
          'name' => 'actual_behavior',
          'required' => 0,
          'rows' => 4,
          'storage_name' => 'actual_behavior',
          'type' => 'textarea',
        ),
        'app_version' => 
        array (
          'canonical_name' => 'app_version',
          'instructions' => 'Stadion version at time of submission',
          'key' => 'field_feedback_app_version',
          'label' => 'App Version',
          'name' => 'app_version',
          'required' => 0,
          'storage_name' => 'app_version',
          'type' => 'text',
        ),
        'browser_info' => 
        array (
          'canonical_name' => 'browser_info',
          'instructions' => 'Browser and OS information (auto-captured)',
          'key' => 'field_feedback_browser_info',
          'label' => 'Browser Info',
          'name' => 'browser_info',
          'required' => 0,
          'storage_name' => 'browser_info',
          'type' => 'text',
        ),
        'expected_behavior' => 
        array (
          'canonical_name' => 'expected_behavior',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_feedback_type',
                'operator' => '==',
                'value' => 'bug',
              ),
            ),
          ),
          'instructions' => 'What did you expect to happen?',
          'key' => 'field_feedback_expected_behavior',
          'label' => 'Expected Behavior',
          'name' => 'expected_behavior',
          'required' => 0,
          'rows' => 4,
          'storage_name' => 'expected_behavior',
          'type' => 'textarea',
        ),
        'feedback_type' => 
        array (
          'ajax' => 0,
          'allow_null' => 0,
          'canonical_name' => 'feedback_type',
          'choices' => 
          array (
            'bug' => 'Bug Report',
            'feature_request' => 'Feature Request',
          ),
          'default_value' => '',
          'instructions' => '',
          'key' => 'field_feedback_type',
          'label' => 'Type',
          'multiple' => 0,
          'name' => 'feedback_type',
          'required' => 1,
          'return_format' => 'value',
          'storage_name' => 'feedback_type',
          'type' => 'select',
          'ui' => 0,
        ),
        'priority' => 
        array (
          'ajax' => 0,
          'allow_null' => 0,
          'canonical_name' => 'priority',
          'choices' => 
          array (
            'critical' => 'Critical',
            'high' => 'High',
            'low' => 'Low',
            'medium' => 'Medium',
          ),
          'default_value' => 'medium',
          'instructions' => '',
          'key' => 'field_feedback_priority',
          'label' => 'Priority',
          'multiple' => 0,
          'name' => 'priority',
          'required' => 0,
          'return_format' => 'value',
          'storage_name' => 'priority',
          'type' => 'select',
          'ui' => 0,
        ),
        'status' => 
        array (
          'ajax' => 0,
          'allow_null' => 0,
          'canonical_name' => 'status',
          'choices' => 
          array (
            'declined' => 'Declined',
            'in_progress' => 'In Progress',
            'new' => 'New',
            'resolved' => 'Resolved',
          ),
          'default_value' => 'new',
          'instructions' => '',
          'key' => 'field_feedback_status',
          'label' => 'Status',
          'multiple' => 0,
          'name' => 'status',
          'required' => 1,
          'return_format' => 'value',
          'storage_name' => 'status',
          'type' => 'select',
          'ui' => 0,
        ),
        'steps_to_reproduce' => 
        array (
          'canonical_name' => 'steps_to_reproduce',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_feedback_type',
                'operator' => '==',
                'value' => 'bug',
              ),
            ),
          ),
          'instructions' => 'Describe the steps to reproduce this issue',
          'key' => 'field_feedback_steps_to_reproduce',
          'label' => 'Steps to Reproduce',
          'name' => 'steps_to_reproduce',
          'required' => 0,
          'rows' => 4,
          'storage_name' => 'steps_to_reproduce',
          'type' => 'textarea',
        ),
        'url_context' => 
        array (
          'canonical_name' => 'url_context',
          'instructions' => 'Page URL where feedback was submitted',
          'key' => 'field_feedback_url_context',
          'label' => 'URL Context',
          'name' => 'url_context',
          'required' => 0,
          'storage_name' => 'url_context',
          'type' => 'text',
        ),
        'use_case' => 
        array (
          'canonical_name' => 'use_case',
          'conditional_logic' => 
          array (
            0 => 
            array (
              0 => 
              array (
                'field' => 'field_feedback_type',
                'operator' => '==',
                'value' => 'feature_request',
              ),
            ),
          ),
          'instructions' => 'Describe how you would use this feature',
          'key' => 'field_feedback_use_case',
          'label' => 'Use Case',
          'name' => 'use_case',
          'required' => 0,
          'rows' => 4,
          'storage_name' => 'use_case',
          'type' => 'textarea',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_invoice' => 
    array (
      'fields' => 
      array (
        'due_date' => 
        array (
          'canonical_name' => 'due_date',
          'display_format' => 'd-m-Y',
          'instructions' => 'Datum waarop de betaling vervalt',
          'key' => 'field_invoice_due_date',
          'label' => 'Vervaldatum',
          'name' => 'due_date',
          'required' => 0,
          'return_format' => 'Ymd',
          'storage_format' => 'Ymd',
          'storage_name' => 'due_date',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'invoice_number' => 
        array (
          'canonical_name' => 'invoice_number',
          'instructions' => 'Wordt automatisch gegenereerd',
          'key' => 'field_invoice_number',
          'label' => 'Factuurnummer',
          'name' => 'invoice_number',
          'readonly' => 1,
          'required' => 1,
          'storage_name' => 'invoice_number',
          'type' => 'text',
        ),
        'invoice_type' => 
        array (
          'allow_null' => 1,
          'canonical_name' => 'invoice_type',
          'choices' => 
          array (
            'discipline' => 'Tuchtzaak',
            'membership' => 'Lidmaatschapsbijdrage',
            'tournament' => 'Toernooi',
            'ticket' => 'Kaartverkoop',
          ),
          'default_value' => 'discipline',
          'instructions' => 'Type factuur: handmatig, tuchtzaak, lidmaatschapsbijdrage of toernooi',
          'key' => 'field_invoice_type',
          'label' => 'Factuurtype',
          'name' => 'invoice_type',
          'required' => 0,
          'storage_name' => 'invoice_type',
          'type' => 'select',
        ),
        'line_items' => 
        array (
          'button_label' => 'Voeg regel toe',
          'canonical_name' => 'line_items',
          'instructions' => 'Factuurregels met gekoppelde tuchtzaken',
          'key' => 'field_invoice_line_items',
          'label' => 'Regelitems',
          'layout' => 'table',
          'name' => 'line_items',
          'required' => 0,
          'storage_name' => 'line_items',
          'sub_fields' => 
          array (
            'amount' => 
            array (
              'canonical_name' => 'amount',
              'instructions' => '',
              'key' => 'field_invoice_line_amount',
              'label' => 'Bedrag',
              'min' => 0,
              'name' => 'amount',
              'prepend' => '€',
              'required' => 1,
              'step' => 0.01,
              'storage_name' => 'amount',
              'type' => 'number',
            ),
            'description' => 
            array (
              'canonical_name' => 'description',
              'instructions' => '',
              'key' => 'field_invoice_line_description',
              'label' => 'Omschrijving',
              'name' => 'description',
              'required' => 0,
              'storage_name' => 'description',
              'type' => 'text',
            ),
            'discipline_case' => 
            array (
              'allow_null' => 0,
              'canonical_name' => 'discipline_case',
              'instructions' => '',
              'key' => 'field_invoice_line_discipline_case',
              'label' => 'Tuchtzaak',
              'multiple' => 0,
              'name' => 'discipline_case',
              'post_type' => 
              array (
                0 => 'discipline_case',
              ),
              'required' => 1,
              'return_format' => 'id',
              'storage_name' => 'discipline_case',
              'type' => 'post_object',
            ),
          ),
          'type' => 'repeater',
        ),
        'payment_link' => 
        array (
          'canonical_name' => 'payment_link',
          'instructions' => 'URL naar Rabobank betaalverzoek',
          'key' => 'field_invoice_payment_link',
          'label' => 'Betaallink',
          'name' => 'payment_link',
          'required' => 0,
          'storage_name' => 'payment_link',
          'type' => 'url',
        ),
        'pdf_path' => 
        array (
          'canonical_name' => 'pdf_path',
          'instructions' => 'Relatief pad naar gegenereerde PDF (intern gebruik)',
          'key' => 'field_invoice_pdf_path',
          'label' => 'PDF pad',
          'name' => 'pdf_path',
          'read_only' => 1,
          'required' => 0,
          'storage_name' => 'pdf_path',
          'type' => 'text',
        ),
        'person' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'person',
          'instructions' => 'Persoon aan wie de factuur is gericht',
          'key' => 'field_invoice_person',
          'label' => 'Persoon',
          'multiple' => 0,
          'name' => 'person',
          'post_type' => 
          array (
            0 => 'person',
          ),
          'required' => 1,
          'return_format' => 'id',
          'storage_name' => 'person',
          'type' => 'post_object',
        ),
        'qr_code_path' => 
        array (
          'canonical_name' => 'qr_code_path',
          'instructions' => 'Relatief pad naar QR code PNG (intern gebruik)',
          'key' => 'field_invoice_qr_code_path',
          'label' => 'QR code pad',
          'name' => 'qr_code_path',
          'read_only' => 1,
          'required' => 0,
          'storage_name' => 'qr_code_path',
          'type' => 'text',
        ),
        'sent_date' => 
        array (
          'canonical_name' => 'sent_date',
          'display_format' => 'd-m-Y',
          'instructions' => 'Datum waarop de factuur is verstuurd',
          'key' => 'field_invoice_sent_date',
          'label' => 'Verzenddatum',
          'name' => 'sent_date',
          'required' => 0,
          'return_format' => 'Ymd',
          'storage_format' => 'Ymd',
          'storage_name' => 'sent_date',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'status' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'status',
          'choices' => 
          array (
            'draft' => 'Concept',
            'overdue' => 'Verlopen',
            'paid' => 'Betaald',
            'sent' => 'Verstuurd',
          ),
          'default_value' => 'draft',
          'instructions' => 'Huidige status van de factuur',
          'key' => 'field_invoice_status',
          'label' => 'Status',
          'name' => 'status',
          'required' => 1,
          'storage_name' => 'status',
          'type' => 'select',
        ),
        'total_amount' => 
        array (
          'canonical_name' => 'total_amount',
          'instructions' => 'Totaal van alle regelitems',
          'key' => 'field_invoice_total_amount',
          'label' => 'Totaalbedrag',
          'min' => 0,
          'name' => 'total_amount',
          'prepend' => '€',
          'required' => 1,
          'step' => 0.01,
          'storage_name' => 'total_amount',
          'type' => 'number',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_park_closure' => [ 'kind' => 'post', 'fields' => [
      'starts_at' => [ 'canonical_name' => 'starts_at', 'name' => 'starts_at', 'storage_name' => 'starts_at', 'key' => 'field_park_closure_starts_at', 'label' => 'starts_at', 'type' => 'date_picker', 'return_format' => 'Ymd', 'display_format' => 'd-m-Y', 'required' => 1 ],
      'ends_at' => [ 'canonical_name' => 'ends_at', 'name' => 'ends_at', 'storage_name' => 'ends_at', 'key' => 'field_park_closure_ends_at', 'label' => 'ends_at', 'type' => 'date_picker', 'return_format' => 'Ymd', 'display_format' => 'd-m-Y', 'required' => 1 ],
      'event_color' => [ 'canonical_name' => 'event_color', 'name' => 'event_color', 'storage_name' => 'event_color', 'key' => 'field_park_event_color', 'label' => 'Evenementkleur', 'type' => 'select', 'choices' => [ 'blue' => 'Blauw', 'green' => 'Groen', 'violet' => 'Paars', 'rose' => 'Roze' ] ],
    ] ],
    'rondo_training' => [ 'kind' => 'post', 'fields' => [
'cancellations' => [ 'canonical_name' => 'cancellations', 'name' => 'cancellations', 'storage_name' => 'cancellations', 'key' => 'field_training_cancellations', 'label' => 'Afmeldingen', 'type' => 'repeater', 'sub_fields' => [
'date' => [ 'canonical_name' => 'date', 'name' => 'date', 'storage_name' => 'date', 'key' => 'field_training_cancel_date', 'label' => 'date', 'type' => 'date_picker' ],
'block_id' => [ 'canonical_name' => 'block_id', 'name' => 'block_id', 'storage_name' => 'block_id', 'key' => 'field_training_cancel_block_id', 'label' => 'block_id', 'type' => 'text' ],
'team_id' => [ 'canonical_name' => 'team_id', 'name' => 'team_id', 'storage_name' => 'team_id', 'key' => 'field_training_cancel_team_id', 'label' => 'team_id', 'type' => 'number' ],
'cancelled' => [ 'canonical_name' => 'cancelled', 'name' => 'cancelled', 'storage_name' => 'cancelled', 'key' => 'field_training_cancel_cancelled', 'label' => 'cancelled', 'type' => 'true_false' ],
'revision' => [ 'canonical_name' => 'revision', 'name' => 'revision', 'storage_name' => 'revision', 'key' => 'field_training_cancel_revision', 'label' => 'revision', 'type' => 'number' ],
'changed_by' => [ 'canonical_name' => 'changed_by', 'name' => 'changed_by', 'storage_name' => 'changed_by', 'key' => 'field_training_cancel_changed_by', 'label' => 'changed_by', 'type' => 'number' ],
'changed_at' => [ 'canonical_name' => 'changed_at', 'name' => 'changed_at', 'storage_name' => 'changed_at', 'key' => 'field_training_cancel_changed_at', 'label' => 'changed_at', 'type' => 'text' ],
] ],
'season' => [ 'canonical_name' => 'season', 'name' => 'season', 'storage_name' => 'season', 'key' => 'field_training_season', 'label' => 'season', 'type' => 'text' ],
'revision' => [ 'canonical_name' => 'revision', 'name' => 'revision', 'storage_name' => 'revision', 'key' => 'field_training_revision', 'label' => 'revision', 'type' => 'number', 'default_value' => 0 ],
'blocks' => [ 'canonical_name' => 'blocks', 'name' => 'blocks', 'storage_name' => 'blocks', 'key' => 'field_training_blocks', 'label' => 'blocks', 'type' => 'repeater', 'sub_fields' => [
'age_group_id' => [ 'canonical_name' => 'age_group_id', 'name' => 'age_group_id', 'storage_name' => 'age_group_id', 'key' => 'field_training_age_group_id', 'label' => 'age_group_id', 'type' => 'text', 'default_value' => '' ],
'block_id' => [ 'canonical_name' => 'block_id', 'name' => 'block_id', 'storage_name' => 'block_id', 'key' => 'field_training_block_id', 'label' => 'block_id', 'type' => 'text' ],
'label' => [ 'canonical_name' => 'label', 'name' => 'label', 'storage_name' => 'label', 'key' => 'field_training_label', 'label' => 'label', 'type' => 'text' ],
'team_ids' => [ 'canonical_name' => 'team_ids', 'name' => 'team_ids', 'storage_name' => 'team_ids', 'key' => 'field_training_team_ids', 'label' => 'team_ids', 'type' => 'relationship', 'post_type' => ['team'], 'return_format' => 'id' ],
'pitch_id' => [ 'canonical_name' => 'pitch_id', 'name' => 'pitch_id', 'storage_name' => 'pitch_id', 'key' => 'field_training_pitch_id', 'label' => 'pitch_id', 'type' => 'text' ],
'day' => [ 'canonical_name' => 'day', 'name' => 'day', 'storage_name' => 'day', 'key' => 'field_training_day', 'label' => 'day', 'type' => 'number' ],
'start' => [ 'canonical_name' => 'start', 'name' => 'start', 'storage_name' => 'start', 'key' => 'field_training_start', 'label' => 'start', 'type' => 'time_picker', 'return_format' => 'H:i', 'display_format' => 'H:i' ],
'duration' => [ 'canonical_name' => 'duration', 'name' => 'duration', 'storage_name' => 'duration', 'key' => 'field_training_duration', 'label' => 'duration', 'type' => 'number' ],
'size' => [ 'canonical_name' => 'size', 'name' => 'size', 'storage_name' => 'size', 'key' => 'field_training_size', 'label' => 'size', 'type' => 'number' ],
'offset' => [ 'canonical_name' => 'offset', 'name' => 'offset', 'storage_name' => 'offset', 'key' => 'field_training_offset', 'label' => 'offset', 'type' => 'number' ],
] ],
] ],
    'rondo_room' =>
    array (
      'fields' =>
      array (
        'access_before_minutes' =>
        array (
          'canonical_name' => 'access_before_minutes',
          'default_value' => 5,
          'key' => 'field_room_access_before_minutes',
          'label' => 'Presentatietoegang vooraf',
          'min' => 0,
          'name' => 'access_before_minutes',
          'storage_name' => 'access_before_minutes',
          'type' => 'number',
        ),
        'archived' =>
        array (
          'canonical_name' => 'archived',
          'default_value' => 0,
          'key' => 'field_room_archived',
          'label' => 'Gearchiveerd',
          'name' => 'archived',
          'storage_name' => 'archived',
          'type' => 'true_false',
        ),
        'booking_enabled' =>
        array (
          'canonical_name' => 'booking_enabled',
          'default_value' => 1,
          'key' => 'field_room_booking_enabled',
          'label' => 'Reserveerbaar',
          'name' => 'booking_enabled',
          'storage_name' => 'booking_enabled',
          'type' => 'true_false',
        ),
        'booking_interval_minutes' =>
        array (
          'canonical_name' => 'booking_interval_minutes',
          'default_value' => 15,
          'key' => 'field_room_booking_interval_minutes',
          'label' => 'Boekingsinterval',
          'min' => 5,
          'name' => 'booking_interval_minutes',
          'storage_name' => 'booking_interval_minutes',
          'type' => 'number',
        ),
        'capacity' =>
        array (
          'canonical_name' => 'capacity',
          'default_value' => 0,
          'key' => 'field_room_capacity',
          'label' => 'Capaciteit',
          'min' => 0,
          'name' => 'capacity',
          'storage_name' => 'capacity',
          'type' => 'number',
        ),
        'changeover_buffer_minutes' =>
        array (
          'canonical_name' => 'changeover_buffer_minutes',
          'default_value' => 0,
          'key' => 'field_room_changeover_buffer_minutes',
          'label' => 'Wisseltijd',
          'min' => 0,
          'name' => 'changeover_buffer_minutes',
          'storage_name' => 'changeover_buffer_minutes',
          'type' => 'number',
        ),
        'description' =>
        array (
          'canonical_name' => 'description',
          'key' => 'field_room_description',
          'label' => 'Omschrijving',
          'name' => 'description',
          'storage_name' => 'description',
          'type' => 'textarea',
        ),
        'display_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'display_id',
          'key' => 'field_room_display_id',
          'label' => 'Club TV-scherm',
          'name' => 'display_id',
          'post_type' =>
          array (
            0 => 'rondo_display',
          ),
          'return_format' => 'id',
          'storage_name' => 'display_id',
          'type' => 'post_object',
        ),
        'extension_increment_minutes' =>
        array (
          'canonical_name' => 'extension_increment_minutes',
          'default_value' => 15,
          'key' => 'field_room_extension_increment_minutes',
          'label' => 'Verlengstap',
          'min' => 5,
          'name' => 'extension_increment_minutes',
          'storage_name' => 'extension_increment_minutes',
          'type' => 'number',
        ),
        'facilities' =>
        array (
          'canonical_name' => 'facilities',
          'key' => 'field_room_facilities',
          'label' => 'Faciliteiten',
          'name' => 'facilities',
          'storage_name' => 'facilities',
          'sub_fields' =>
          array (
            'name' =>
            array (
              'canonical_name' => 'name',
              'key' => 'field_room_facility_name',
              'label' => 'Faciliteit',
              'name' => 'name',
              'storage_name' => 'name',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'location' =>
        array (
          'canonical_name' => 'location',
          'key' => 'field_room_location',
          'label' => 'Locatie',
          'name' => 'location',
          'storage_name' => 'location',
          'type' => 'text',
        ),
        'maximum_advance_days' =>
        array (
          'canonical_name' => 'maximum_advance_days',
          'default_value' => 90,
          'key' => 'field_room_maximum_advance_days',
          'label' => 'Maximaal vooruit boeken',
          'min' => 1,
          'name' => 'maximum_advance_days',
          'storage_name' => 'maximum_advance_days',
          'type' => 'number',
        ),
        'maximum_duration_minutes' =>
        array (
          'canonical_name' => 'maximum_duration_minutes',
          'default_value' => 240,
          'key' => 'field_room_maximum_duration_minutes',
          'label' => 'Maximale duur',
          'min' => 15,
          'name' => 'maximum_duration_minutes',
          'storage_name' => 'maximum_duration_minutes',
          'type' => 'number',
        ),
        'member_instructions' =>
        array (
          'canonical_name' => 'member_instructions',
          'key' => 'field_room_member_instructions',
          'label' => 'Instructies voor gebruikers',
          'name' => 'member_instructions',
          'storage_name' => 'member_instructions',
          'type' => 'textarea',
        ),
        'minimum_duration_minutes' =>
        array (
          'canonical_name' => 'minimum_duration_minutes',
          'default_value' => 30,
          'key' => 'field_room_minimum_duration_minutes',
          'label' => 'Minimale duur',
          'min' => 5,
          'name' => 'minimum_duration_minutes',
          'storage_name' => 'minimum_duration_minutes',
          'type' => 'number',
        ),
        'minimum_notice_minutes' =>
        array (
          'canonical_name' => 'minimum_notice_minutes',
          'default_value' => 0,
          'key' => 'field_room_minimum_notice_minutes',
          'label' => 'Minimale voorbereidingstijd',
          'min' => 0,
          'name' => 'minimum_notice_minutes',
          'storage_name' => 'minimum_notice_minutes',
          'type' => 'number',
        ),
        'opening_hours' =>
        array (
          'canonical_name' => 'opening_hours',
          'key' => 'field_room_opening_hours',
          'label' => 'Openingstijden',
          'name' => 'opening_hours',
          'storage_name' => 'opening_hours',
          'sub_fields' =>
          array (
            'day' =>
            array (
              'canonical_name' => 'day',
              'key' => 'field_room_opening_day',
              'label' => 'Weekdag',
              'name' => 'day',
              'storage_name' => 'day',
              'type' => 'number',
            ),
            'start_time' =>
            array (
              'canonical_name' => 'start_time',
              'key' => 'field_room_opening_start',
              'label' => 'Vanaf',
              'name' => 'start_time',
              'storage_name' => 'start_time',
              'type' => 'text',
            ),
            'end_time' =>
            array (
              'canonical_name' => 'end_time',
              'key' => 'field_room_opening_end',
              'label' => 'Tot',
              'name' => 'end_time',
              'storage_name' => 'end_time',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'presentation_controlled' =>
        array (
          'canonical_name' => 'presentation_controlled',
          'default_value' => 0,
          'key' => 'field_room_presentation_controlled',
          'label' => 'Presentatie via reservering',
          'name' => 'presentation_controlled',
          'storage_name' => 'presentation_controlled',
          'type' => 'true_false',
        ),
        'sort_order' =>
        array (
          'canonical_name' => 'sort_order',
          'default_value' => 0,
          'key' => 'field_room_sort_order',
          'label' => 'Volgorde',
          'name' => 'sort_order',
          'storage_name' => 'sort_order',
          'type' => 'number',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_room_booking' =>
    array (
      'fields' =>
      array (
        'age_group_key' =>
        array (
          'canonical_name' => 'age_group_key',
          'key' => 'field_room_booking_age_group_key',
          'label' => 'Jaarlaag',
          'name' => 'age_group_key',
          'storage_name' => 'age_group_key',
          'type' => 'text',
        ),
        'authorized_presenter_user_ids' =>
        array (
          'canonical_name' => 'authorized_presenter_user_ids',
          'key' => 'field_room_booking_presenter_users',
          'label' => 'Presentatoren',
          'name' => 'authorized_presenter_user_ids',
          'storage_name' => 'authorized_presenter_user_ids',
          'type' => 'relationship',
        ),
        'booking_context_type' =>
        array (
          'canonical_name' => 'booking_context_type',
          'key' => 'field_room_booking_context_type',
          'label' => 'Groepstype',
          'name' => 'booking_context_type',
          'storage_name' => 'booking_context_type',
          'type' => 'select',
        ),
        'booking_type' =>
        array (
          'canonical_name' => 'booking_type',
          'default_value' => 'member_reservation',
          'key' => 'field_room_booking_type',
          'label' => 'Reserveringstype',
          'name' => 'booking_type',
          'storage_name' => 'booking_type',
          'type' => 'select',
        ),
        'cancellation_reason' =>
        array (
          'canonical_name' => 'cancellation_reason',
          'key' => 'field_room_booking_cancellation_reason',
          'label' => 'Annuleringsreden',
          'name' => 'cancellation_reason',
          'storage_name' => 'cancellation_reason',
          'type' => 'textarea',
        ),
        'cancelled_at' =>
        array (
          'canonical_name' => 'cancelled_at',
          'key' => 'field_room_booking_cancelled_at',
          'label' => 'Geannuleerd op',
          'name' => 'cancelled_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'cancelled_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'cancelled_by_user_id' =>
        array (
          'canonical_name' => 'cancelled_by_user_id',
          'key' => 'field_room_booking_cancelled_by',
          'label' => 'Geannuleerd door',
          'name' => 'cancelled_by_user_id',
          'storage_name' => 'cancelled_by_user_id',
          'type' => 'number',
        ),
        'commissie_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'commissie_id',
          'key' => 'field_room_booking_commissie_id',
          'label' => 'Commissie',
          'name' => 'commissie_id',
          'post_type' =>
          array (
            0 => 'commissie',
          ),
          'return_format' => 'id',
          'storage_name' => 'commissie_id',
          'type' => 'post_object',
        ),
        'context_label_snapshot' =>
        array (
          'canonical_name' => 'context_label_snapshot',
          'key' => 'field_room_booking_context_label',
          'label' => 'Groepsnaam',
          'name' => 'context_label_snapshot',
          'storage_name' => 'context_label_snapshot',
          'type' => 'text',
        ),
        'created_by_user_id' =>
        array (
          'canonical_name' => 'created_by_user_id',
          'key' => 'field_room_booking_created_by',
          'label' => 'Aangemaakt door',
          'name' => 'created_by_user_id',
          'storage_name' => 'created_by_user_id',
          'type' => 'number',
        ),
        'eligibility_team_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'eligibility_team_id',
          'key' => 'field_room_booking_eligibility_team',
          'label' => 'Kwalificerend team',
          'name' => 'eligibility_team_id',
          'post_type' =>
          array (
            0 => 'team',
          ),
          'return_format' => 'id',
          'storage_name' => 'eligibility_team_id',
          'type' => 'post_object',
        ),
        'end_datetime' =>
        array (
          'canonical_name' => 'end_datetime',
          'key' => 'field_room_booking_end_datetime',
          'label' => 'Einde',
          'name' => 'end_datetime',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'end_datetime',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'extended_until' =>
        array (
          'canonical_name' => 'extended_until',
          'key' => 'field_room_booking_extended_until',
          'label' => 'Verlengd tot',
          'name' => 'extended_until',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'extended_until',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'holder_person_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'holder_person_id',
          'key' => 'field_room_booking_holder_person',
          'label' => 'Houder',
          'name' => 'holder_person_id',
          'post_type' =>
          array (
            0 => 'person',
          ),
          'return_format' => 'id',
          'storage_name' => 'holder_person_id',
          'type' => 'post_object',
        ),
        'holder_user_id' =>
        array (
          'canonical_name' => 'holder_user_id',
          'key' => 'field_room_booking_holder_user',
          'label' => 'Houderaccount',
          'name' => 'holder_user_id',
          'storage_name' => 'holder_user_id',
          'type' => 'number',
        ),
        'last_changed_by_user_id' =>
        array (
          'canonical_name' => 'last_changed_by_user_id',
          'key' => 'field_room_booking_last_changed_by',
          'label' => 'Laatst gewijzigd door',
          'name' => 'last_changed_by_user_id',
          'storage_name' => 'last_changed_by_user_id',
          'type' => 'number',
        ),
        'original_end_datetime' =>
        array (
          'canonical_name' => 'original_end_datetime',
          'key' => 'field_room_booking_original_end',
          'label' => 'Oorspronkelijk einde',
          'name' => 'original_end_datetime',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'original_end_datetime',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'presentation_override' =>
        array (
          'canonical_name' => 'presentation_override',
          'default_value' => 'inherit',
          'key' => 'field_room_booking_presentation_override',
          'label' => 'Presentatie-override',
          'name' => 'presentation_override',
          'storage_name' => 'presentation_override',
          'type' => 'select',
        ),
        'private_notes' =>
        array (
          'canonical_name' => 'private_notes',
          'key' => 'field_room_booking_private_notes',
          'label' => 'Privénotities',
          'name' => 'private_notes',
          'storage_name' => 'private_notes',
          'type' => 'textarea',
        ),
        'purpose' =>
        array (
          'canonical_name' => 'purpose',
          'key' => 'field_room_booking_purpose',
          'label' => 'Doel',
          'name' => 'purpose',
          'storage_name' => 'purpose',
          'type' => 'text',
        ),
        'room_id' =>
        array (
          'allow_null' => 0,
          'canonical_name' => 'room_id',
          'key' => 'field_room_booking_room_id',
          'label' => 'Ruimte',
          'name' => 'room_id',
          'post_type' =>
          array (
            0 => 'rondo_room',
          ),
          'return_format' => 'id',
          'storage_name' => 'room_id',
          'type' => 'post_object',
        ),
        'start_datetime' =>
        array (
          'canonical_name' => 'start_datetime',
          'key' => 'field_room_booking_start_datetime',
          'label' => 'Start',
          'name' => 'start_datetime',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'start_datetime',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'status' =>
        array (
          'canonical_name' => 'status',
          'default_value' => 'confirmed',
          'key' => 'field_room_booking_status',
          'label' => 'Status',
          'name' => 'status',
          'storage_name' => 'status',
          'type' => 'select',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_tournament' =>
    array (
      'fields' =>
      array (
        'created_by_user_id' =>
        array (
          'canonical_name' => 'created_by_user_id',
          'key' => 'field_tournament_created_by_user_id',
          'label' => 'Aangemaakt door',
          'name' => 'created_by_user_id',
          'storage_name' => 'created_by_user_id',
          'type' => 'number',
        ),
        'description' =>
        array (
          'canonical_name' => 'description',
          'key' => 'field_tournament_description',
          'label' => 'Uitnodiging en praktische informatie',
          'name' => 'description',
          'storage_name' => 'description',
          'type' => 'textarea',
        ),
        'external_deadline' =>
        array (
          'canonical_name' => 'external_deadline',
          'key' => 'field_tournament_external_deadline',
          'label' => 'Externe deadline',
          'name' => 'external_deadline',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'external_deadline',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'external_status' =>
        array (
          'canonical_name' => 'external_status',
          'default_value' => 'not_processed',
          'key' => 'field_tournament_external_status',
          'label' => 'Externe voortgang',
          'name' => 'external_status',
          'storage_name' => 'external_status',
          'type' => 'select',
        ),
        'external_status_changed_at' =>
        array (
          'canonical_name' => 'external_status_changed_at',
          'key' => 'field_tournament_external_status_changed_at',
          'label' => 'Externe voortgang gewijzigd op',
          'name' => 'external_status_changed_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'external_status_changed_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'internal_deadline' =>
        array (
          'canonical_name' => 'internal_deadline',
          'key' => 'field_tournament_internal_deadline',
          'label' => 'Interne deadline',
          'name' => 'internal_deadline',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'internal_deadline',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'lifecycle_status' =>
        array (
          'canonical_name' => 'lifecycle_status',
          'default_value' => 'draft',
          'key' => 'field_tournament_lifecycle_status',
          'label' => 'Status',
          'name' => 'lifecycle_status',
          'storage_name' => 'lifecycle_status',
          'type' => 'select',
        ),
        'location' =>
        array (
          'canonical_name' => 'location',
          'key' => 'field_tournament_location',
          'label' => 'Locatie',
          'name' => 'location',
          'storage_name' => 'location',
          'type' => 'text',
        ),
        'organizer' =>
        array (
          'canonical_name' => 'organizer',
          'key' => 'field_tournament_organizer',
          'label' => 'Organisator',
          'name' => 'organizer',
          'storage_name' => 'organizer',
          'type' => 'text',
        ),
        'payment_deadline' =>
        array (
          'canonical_name' => 'payment_deadline',
          'key' => 'field_tournament_payment_deadline',
          'label' => 'Betaaldeadline',
          'name' => 'payment_deadline',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'payment_deadline',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'payment_reminder_days' =>
        array (
          'canonical_name' => 'payment_reminder_days',
          'key' => 'field_tournament_payment_reminder_days',
          'label' => 'Betaalherinneringen',
          'name' => 'payment_reminder_days',
          'storage_name' => 'payment_reminder_days',
          'sub_fields' =>
          array (
            'days_before' =>
            array (
              'canonical_name' => 'days_before',
              'key' => 'field_tournament_payment_reminder_days_before',
              'label' => 'Dagen voor betaaldeadline',
              'min' => 0,
              'name' => 'days_before',
              'storage_name' => 'days_before',
              'type' => 'number',
            ),
          ),
          'type' => 'repeater',
        ),
        'pricing_rules' =>
        array (
          'canonical_name' => 'pricing_rules',
          'key' => 'field_tournament_pricing_rules',
          'label' => 'Tarieven en spelvormen',
          'name' => 'pricing_rules',
          'storage_name' => 'pricing_rules',
          'sub_fields' =>
          array (
            'amount' =>
            array (
              'canonical_name' => 'amount',
              'key' => 'field_tournament_pricing_amount',
              'label' => 'Bedrag per team',
              'min' => 0,
              'name' => 'amount',
              'storage_name' => 'amount',
              'type' => 'number',
            ),
            'game_format' =>
            array (
              'canonical_name' => 'game_format',
              'key' => 'field_tournament_pricing_game_format',
              'label' => 'Spelvorm',
              'name' => 'game_format',
              'storage_name' => 'game_format',
              'type' => 'text',
            ),
            'max_age' =>
            array (
              'canonical_name' => 'max_age',
              'key' => 'field_tournament_pricing_max_age',
              'label' => 'Tot en met O',
              'min' => 1,
              'name' => 'max_age',
              'storage_name' => 'max_age',
              'type' => 'number',
            ),
            'min_age' =>
            array (
              'canonical_name' => 'min_age',
              'key' => 'field_tournament_pricing_min_age',
              'label' => 'Vanaf O',
              'min' => 1,
              'name' => 'min_age',
              'storage_name' => 'min_age',
              'type' => 'number',
            ),
          ),
          'type' => 'repeater',
        ),
        'program_attachment_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'program_attachment_id',
          'key' => 'field_tournament_program_attachment_id',
          'label' => 'Programmabestand',
          'library' => 'all',
          'mime_types' => 'pdf',
          'name' => 'program_attachment_id',
          'return_format' => 'id',
          'storage_name' => 'program_attachment_id',
          'type' => 'file',
        ),
        'program_message' =>
        array (
          'canonical_name' => 'program_message',
          'key' => 'field_tournament_program_message',
          'label' => 'Programmatekst',
          'name' => 'program_message',
          'storage_name' => 'program_message',
          'type' => 'textarea',
        ),
        'program_sent_at' =>
        array (
          'canonical_name' => 'program_sent_at',
          'key' => 'field_tournament_program_sent_at',
          'label' => 'Programma verzonden op',
          'name' => 'program_sent_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'program_sent_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'program_url' =>
        array (
          'canonical_name' => 'program_url',
          'key' => 'field_tournament_program_url',
          'label' => 'Programmalink',
          'name' => 'program_url',
          'storage_name' => 'program_url',
          'type' => 'url',
        ),
        'published_at' =>
        array (
          'canonical_name' => 'published_at',
          'key' => 'field_tournament_published_at',
          'label' => 'Gepubliceerd op',
          'name' => 'published_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'published_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'published_by_user_id' =>
        array (
          'canonical_name' => 'published_by_user_id',
          'key' => 'field_tournament_published_by_user_id',
          'label' => 'Gepubliceerd door',
          'name' => 'published_by_user_id',
          'storage_name' => 'published_by_user_id',
          'type' => 'number',
        ),
        'schedule' =>
        array (
          'canonical_name' => 'schedule',
          'key' => 'field_tournament_schedule',
          'label' => 'Programma per leeftijd',
          'name' => 'schedule',
          'storage_name' => 'schedule',
          'sub_fields' =>
          array (
            'age_group' =>
            array (
              'canonical_name' => 'age_group',
              'key' => 'field_tournament_schedule_age_group',
              'label' => 'Leeftijd',
              'name' => 'age_group',
              'storage_name' => 'age_group',
              'type' => 'text',
            ),
            'location' =>
            array (
              'canonical_name' => 'location',
              'key' => 'field_tournament_schedule_location',
              'label' => 'Locatie',
              'name' => 'location',
              'storage_name' => 'location',
              'type' => 'text',
            ),
            'start_datetime' =>
            array (
              'canonical_name' => 'start_datetime',
              'key' => 'field_tournament_schedule_start_datetime',
              'label' => 'Datum en tijd',
              'name' => 'start_datetime',
              'storage_name' => 'start_datetime',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'target_team_ids' =>
        array (
          'canonical_name' => 'target_team_ids',
          'key' => 'field_tournament_target_team_ids',
          'label' => 'Geselecteerde teams',
          'name' => 'target_team_ids',
          'post_type' =>
          array (
            0 => 'team',
          ),
          'storage_name' => 'target_team_ids',
          'type' => 'relationship',
        ),
        'version' =>
        array (
          'canonical_name' => 'version',
          'default_value' => 1,
          'key' => 'field_tournament_version',
          'label' => 'Versie',
          'min' => 1,
          'name' => 'version',
          'storage_name' => 'version',
          'type' => 'number',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_tourn_entry' =>
    array (
      'fields' =>
      array (
        'age_group_snapshot' =>
        array (
          'canonical_name' => 'age_group_snapshot',
          'key' => 'field_tournament_entry_age_group_snapshot',
          'label' => 'Leeftijdslaag',
          'name' => 'age_group_snapshot',
          'storage_name' => 'age_group_snapshot',
          'type' => 'text',
        ),
        'assignment_snapshot' =>
        array (
          'canonical_name' => 'assignment_snapshot',
          'key' => 'field_tournament_entry_assignment_snapshot',
          'label' => 'Toewijzingssnapshot',
          'name' => 'assignment_snapshot',
          'storage_name' => 'assignment_snapshot',
          'sub_fields' =>
          array (
            'email' =>
            array (
              'canonical_name' => 'email',
              'key' => 'field_tournament_entry_assignment_email',
              'label' => 'E-mail',
              'name' => 'email',
              'storage_name' => 'email',
              'type' => 'email',
            ),
            'name' =>
            array (
              'canonical_name' => 'name',
              'key' => 'field_tournament_entry_assignment_name',
              'label' => 'Naam',
              'name' => 'name',
              'storage_name' => 'name',
              'type' => 'text',
            ),
            'mobile' =>
            array (
              'canonical_name' => 'mobile',
              'key' => 'field_tournament_entry_assignment_mobile',
              'label' => 'Mobiel',
              'name' => 'mobile',
              'storage_name' => 'mobile',
              'type' => 'text',
            ),
            'person_id' =>
            array (
              'canonical_name' => 'person_id',
              'key' => 'field_tournament_entry_assignment_person_id',
              'label' => 'Persoon',
              'name' => 'person_id',
              'storage_name' => 'person_id',
              'type' => 'number',
            ),
            'role' =>
            array (
              'canonical_name' => 'role',
              'key' => 'field_tournament_entry_assignment_role',
              'label' => 'Functie',
              'name' => 'role',
              'storage_name' => 'role',
              'type' => 'text',
            ),
            'user_id' =>
            array (
              'canonical_name' => 'user_id',
              'key' => 'field_tournament_entry_assignment_user_id',
              'label' => 'Gebruiker',
              'name' => 'user_id',
              'storage_name' => 'user_id',
              'type' => 'number',
            ),
          ),
          'type' => 'repeater',
        ),
        'contact_email' =>
        array (
          'canonical_name' => 'contact_email',
          'key' => 'field_tournament_entry_contact_email',
          'label' => 'E-mailadres contactpersoon',
          'name' => 'contact_email',
          'storage_name' => 'contact_email',
          'type' => 'email',
        ),
        'contact_person_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'contact_person_id',
          'key' => 'field_tournament_entry_contact_person',
          'label' => 'Rondo-contactpersoon',
          'name' => 'contact_person_id',
          'post_type' =>
          array (
            0 => 'person',
          ),
          'return_format' => 'id',
          'storage_name' => 'contact_person_id',
          'type' => 'post_object',
        ),
        'contact_mobile' =>
        array (
          'canonical_name' => 'contact_mobile',
          'key' => 'field_tournament_entry_contact_mobile',
          'label' => 'Mobiel contactpersoon',
          'name' => 'contact_mobile',
          'storage_name' => 'contact_mobile',
          'type' => 'text',
        ),
        'contact_name' =>
        array (
          'canonical_name' => 'contact_name',
          'key' => 'field_tournament_entry_contact_name',
          'label' => 'Contactpersoon',
          'name' => 'contact_name',
          'storage_name' => 'contact_name',
          'type' => 'text',
        ),
        'draft_team_entries' =>
        array (
          'canonical_name' => 'draft_team_entries',
          'key' => 'field_tournament_entry_draft_teams',
          'label' => 'Conceptteams',
          'name' => 'draft_team_entries',
          'storage_name' => 'draft_team_entries',
          'sub_fields' =>
          array (
            'player_count' =>
            array (
              'canonical_name' => 'player_count',
              'key' => 'field_tournament_entry_draft_player_count',
              'label' => 'Aantal spelers',
              'min' => 0,
              'name' => 'player_count',
              'storage_name' => 'player_count',
              'type' => 'number',
            ),
            'sequence' =>
            array (
              'canonical_name' => 'sequence',
              'key' => 'field_tournament_entry_draft_sequence',
              'label' => 'Volgnummer',
              'min' => 1,
              'name' => 'sequence',
              'storage_name' => 'sequence',
              'type' => 'number',
            ),
          ),
          'type' => 'repeater',
        ),
        'player_count' =>
        array (
          'canonical_name' => 'player_count',
          'default_value' => 0,
          'key' => 'field_tournament_entry_player_count',
          'label' => 'Totaal spelers',
          'min' => 0,
          'name' => 'player_count',
          'storage_name' => 'player_count',
          'type' => 'number',
        ),
        'invoice_id' =>
        array (
          'allow_null' => 1,
          'canonical_name' => 'invoice_id',
          'key' => 'field_tournament_entry_invoice_id',
          'label' => 'Toernooifactuur',
          'name' => 'invoice_id',
          'post_type' =>
          array (
            0 => 'rondo_invoice',
          ),
          'return_format' => 'id',
          'storage_name' => 'invoice_id',
          'type' => 'post_object',
        ),
        'last_payment_email_at' =>
        array (
          'canonical_name' => 'last_payment_email_at',
          'key' => 'field_tournament_entry_last_payment_email_at',
          'label' => 'Laatste betaalmail',
          'name' => 'last_payment_email_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'last_payment_email_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'payment_reminder_log' =>
        array (
          'canonical_name' => 'payment_reminder_log',
          'key' => 'field_tournament_entry_payment_reminder_log',
          'label' => 'Log betaalmails',
          'name' => 'payment_reminder_log',
          'storage_name' => 'payment_reminder_log',
          'sub_fields' =>
          array (
            'actor_user_id' =>
            array (
              'canonical_name' => 'actor_user_id',
              'key' => 'field_tournament_entry_payment_log_actor_user_id',
              'label' => 'Gebruiker',
              'name' => 'actor_user_id',
              'storage_name' => 'actor_user_id',
              'type' => 'number',
            ),
            'sent_at' =>
            array (
              'canonical_name' => 'sent_at',
              'key' => 'field_tournament_entry_payment_log_sent_at',
              'label' => 'Verzonden op',
              'name' => 'sent_at',
              'storage_name' => 'sent_at',
              'type' => 'text',
            ),
            'sent_count' =>
            array (
              'canonical_name' => 'sent_count',
              'key' => 'field_tournament_entry_payment_log_sent_count',
              'label' => 'Aantal verzonden',
              'min' => 0,
              'name' => 'sent_count',
              'storage_name' => 'sent_count',
              'type' => 'number',
            ),
            'success' =>
            array (
              'canonical_name' => 'success',
              'key' => 'field_tournament_entry_payment_log_success',
              'label' => 'Gelukt',
              'name' => 'success',
              'storage_name' => 'success',
              'type' => 'true_false',
            ),
            'type' =>
            array (
              'canonical_name' => 'type',
              'key' => 'field_tournament_entry_payment_log_type',
              'label' => 'Type',
              'name' => 'type',
              'storage_name' => 'type',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'payment_state' =>
        array (
          'canonical_name' => 'payment_state',
          'default_value' => 'not_applicable',
          'key' => 'field_tournament_entry_payment_state',
          'label' => 'Betaalstatus',
          'name' => 'payment_state',
          'storage_name' => 'payment_state',
          'type' => 'select',
        ),
        'planner_note' =>
        array (
          'canonical_name' => 'planner_note',
          'key' => 'field_tournament_entry_planner_note',
          'label' => 'Interne notitie',
          'name' => 'planner_note',
          'storage_name' => 'planner_note',
          'type' => 'textarea',
        ),
        'price_per_team' =>
        array (
          'canonical_name' => 'price_per_team',
          'default_value' => 0,
          'key' => 'field_tournament_entry_price_per_team',
          'label' => 'Bedrag per team',
          'min' => 0,
          'name' => 'price_per_team',
          'storage_name' => 'price_per_team',
          'type' => 'number',
        ),
        'registered_team_count' =>
        array (
          'canonical_name' => 'registered_team_count',
          'default_value' => 0,
          'key' => 'field_tournament_entry_registered_team_count',
          'label' => 'Aantal ingeschreven teams',
          'min' => 0,
          'name' => 'registered_team_count',
          'storage_name' => 'registered_team_count',
          'type' => 'number',
        ),
        'registration_status' =>
        array (
          'canonical_name' => 'registration_status',
          'default_value' => 'open',
          'key' => 'field_tournament_entry_registration_status',
          'label' => 'Inschrijfstatus',
          'name' => 'registration_status',
          'storage_name' => 'registration_status',
          'type' => 'select',
        ),
        'submitted_at' =>
        array (
          'canonical_name' => 'submitted_at',
          'key' => 'field_tournament_entry_submitted_at',
          'label' => 'Ingeschreven op',
          'name' => 'submitted_at',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'submitted_at',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'submitted_by_user_id' =>
        array (
          'canonical_name' => 'submitted_by_user_id',
          'key' => 'field_tournament_entry_submitted_by_user_id',
          'label' => 'Ingeschreven door',
          'name' => 'submitted_by_user_id',
          'storage_name' => 'submitted_by_user_id',
          'type' => 'number',
        ),
        'submitted_team_entries' =>
        array (
          'canonical_name' => 'submitted_team_entries',
          'key' => 'field_tournament_entry_submitted_teams',
          'label' => 'Definitieve teams',
          'name' => 'submitted_team_entries',
          'storage_name' => 'submitted_team_entries',
          'sub_fields' =>
          array (
            'player_count' =>
            array (
              'canonical_name' => 'player_count',
              'key' => 'field_tournament_entry_submitted_player_count',
              'label' => 'Aantal spelers',
              'min' => 1,
              'name' => 'player_count',
              'storage_name' => 'player_count',
              'type' => 'number',
            ),
            'sequence' =>
            array (
              'canonical_name' => 'sequence',
              'key' => 'field_tournament_entry_submitted_sequence',
              'label' => 'Volgnummer',
              'min' => 1,
              'name' => 'sequence',
              'storage_name' => 'sequence',
              'type' => 'number',
            ),
          ),
          'type' => 'repeater',
        ),
        'team_id' =>
        array (
          'allow_null' => 0,
          'canonical_name' => 'team_id',
          'key' => 'field_tournament_entry_team_id',
          'label' => 'Rondo-team',
          'name' => 'team_id',
          'post_type' =>
          array (
            0 => 'team',
          ),
          'return_format' => 'id',
          'storage_name' => 'team_id',
          'type' => 'post_object',
        ),
        'team_name_snapshot' =>
        array (
          'canonical_name' => 'team_name_snapshot',
          'key' => 'field_tournament_entry_team_name_snapshot',
          'label' => 'Teamnaam',
          'name' => 'team_name_snapshot',
          'storage_name' => 'team_name_snapshot',
          'type' => 'text',
        ),
        'total_amount' =>
        array (
          'canonical_name' => 'total_amount',
          'default_value' => 0,
          'key' => 'field_tournament_entry_total_amount',
          'label' => 'Totaalbedrag',
          'min' => 0,
          'name' => 'total_amount',
          'storage_name' => 'total_amount',
          'type' => 'number',
        ),
        'tournament_id' =>
        array (
          'allow_null' => 0,
          'canonical_name' => 'tournament_id',
          'key' => 'field_tournament_entry_tournament_id',
          'label' => 'Toernooi',
          'name' => 'tournament_id',
          'post_type' =>
          array (
            0 => 'rondo_tournament',
          ),
          'return_format' => 'id',
          'storage_name' => 'tournament_id',
          'type' => 'post_object',
        ),
        'version' =>
        array (
          'canonical_name' => 'version',
          'default_value' => 1,
          'key' => 'field_tournament_entry_version',
          'label' => 'Versie',
          'min' => 1,
          'name' => 'version',
          'storage_name' => 'version',
          'type' => 'number',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_sponsor' =>
    array (
      'fields' =>
      array (
        'address_city' =>
        array (
          'canonical_name' => 'address_city',
          'key' => 'field_sponsor_address_city',
          'label' => 'Plaats',
          'name' => 'address_city',
          'storage_name' => 'address_city',
          'type' => 'text',
        ),
        'address_country' =>
        array (
          'canonical_name' => 'address_country',
          'default_value' => 'Nederland',
          'key' => 'field_sponsor_address_country',
          'label' => 'Land',
          'name' => 'address_country',
          'storage_name' => 'address_country',
          'type' => 'text',
        ),
        'address_country_code' =>
        array (
          'canonical_name' => 'address_country_code',
          'default_value' => 'NL',
          'key' => 'field_sponsor_address_country_code',
          'label' => 'Landcode',
          'maxlength' => 3,
          'name' => 'address_country_code',
          'storage_name' => 'address_country_code',
          'type' => 'text',
        ),
        'address_house_number' =>
        array (
          'canonical_name' => 'address_house_number',
          'key' => 'field_sponsor_address_house_number',
          'label' => 'Huisnummer',
          'name' => 'address_house_number',
          'storage_name' => 'address_house_number',
          'type' => 'text',
        ),
        'address_house_number_addition' =>
        array (
          'canonical_name' => 'address_house_number_addition',
          'key' => 'field_sponsor_address_house_number_addition',
          'label' => 'Toevoeging',
          'name' => 'address_house_number_addition',
          'storage_name' => 'address_house_number_addition',
          'type' => 'text',
        ),
        'address_postal_code' =>
        array (
          'canonical_name' => 'address_postal_code',
          'key' => 'field_sponsor_address_postal_code',
          'label' => 'Postcode',
          'name' => 'address_postal_code',
          'storage_name' => 'address_postal_code',
          'type' => 'text',
        ),
        'address_street_name' =>
        array (
          'canonical_name' => 'address_street_name',
          'key' => 'field_sponsor_address_street_name',
          'label' => 'Straatnaam',
          'name' => 'address_street_name',
          'storage_name' => 'address_street_name',
          'type' => 'text',
        ),
        'club_tv_priority' =>
        array (
          'canonical_name' => 'club_tv_priority',
          'default_value' => 0,
          'instructions' => '0 = niet tonen, 1 = soms, 2 = vaak, 3 = altijd.',
          'key' => 'field_sponsor_club_tv_priority',
          'label' => 'Club TV-weergave',
          'max' => 3,
          'min' => 0,
          'name' => 'club_tv_priority',
          'storage_name' => 'club_tv_priority',
          'type' => 'number',
        ),
        'club_tv_opt_out' =>
        array (
          'canonical_name' => 'club_tv_opt_out',
          'default_value' => 0,
          'instructions' => 'De sponsor wil niet op Club TV of andere narrowcasting-uitingen worden getoond.',
          'key' => 'field_sponsor_club_tv_opt_out',
          'label' => 'Niet tonen op Club TV',
          'name' => 'club_tv_opt_out',
          'storage_name' => 'club_tv_opt_out',
          'type' => 'true_false',
        ),
        'contacts' =>
        array (
          'button_label' => 'Contactpersoon toevoegen',
          'canonical_name' => 'contacts',
          'key' => 'field_sponsor_contacts',
          'label' => 'Contactpersonen',
          'layout' => 'table',
          'name' => 'contacts',
          'storage_name' => 'contacts',
          'sub_fields' =>
          array (
            'contact_role' =>
            array (
              'canonical_name' => 'contact_role',
              'default_value' => 'Contactpersoon',
              'key' => 'field_sponsor_contact_role',
              'label' => 'Contactrol',
              'name' => 'contact_role',
              'storage_name' => 'contact_role',
              'type' => 'text',
            ),
            'is_primary' =>
            array (
              'canonical_name' => 'is_primary',
              'default_value' => 0,
              'key' => 'field_sponsor_contact_is_primary',
              'label' => 'Primair contact',
              'name' => 'is_primary',
              'storage_name' => 'is_primary',
              'type' => 'true_false',
            ),
            'is_primary_pass' =>
            array (
              'canonical_name' => 'is_primary_pass',
              'default_value' => 0,
              'key' => 'field_sponsor_contact_is_primary_pass',
              'label' => 'Primaire pasrelatie',
              'name' => 'is_primary_pass',
              'storage_name' => 'is_primary_pass',
              'type' => 'true_false',
            ),
            'person_id' =>
            array (
              'canonical_name' => 'person_id',
              'key' => 'field_sponsor_contact_person',
              'label' => 'Persoon',
              'name' => 'person_id',
              'post_type' =>
              array (
                0 => 'person',
              ),
              'return_format' => 'id',
              'storage_name' => 'person_id',
              'type' => 'post_object',
            ),
            'receives_pass' =>
            array (
              'canonical_name' => 'receives_pass',
              'default_value' => 1,
              'key' => 'field_sponsor_contact_receives_pass',
              'label' => 'Krijgt sponsorpas',
              'name' => 'receives_pass',
              'storage_name' => 'receives_pass',
              'type' => 'true_false',
            ),
            'sponsit_person_id' =>
            array (
              'canonical_name' => 'sponsit_person_id',
              'key' => 'field_sponsor_contact_sponsit_person_id',
              'label' => 'Sponsit persoon-ID',
              'name' => 'sponsit_person_id',
              'storage_name' => 'sponsit_person_id',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'legacy_person_ids' =>
        array (
          'canonical_name' => 'legacy_person_ids',
          'key' => 'field_sponsor_legacy_person_ids',
          'label' => 'Legacy sponsorpersonen',
          'name' => 'legacy_person_ids',
          'post_type' =>
          array (
            0 => 'person',
          ),
          'return_format' => 'id',
          'storage_name' => 'legacy_person_ids',
          'type' => 'relationship',
        ),
        'sponsor_role' =>
        array (
          'allow_null' => 0,
          'canonical_name' => 'sponsor_role',
          'choices' =>
          array (
            'awc_sponsor' => $sponsor_role_labels['awc_sponsor'],
            'businessclub' => $sponsor_role_labels['businessclub'],
          ),
          'key' => 'field_sponsor_role',
          'label' => 'Sponsorrol',
          'name' => 'sponsor_role',
          'required' => 1,
          'return_format' => 'value',
          'storage_name' => 'sponsor_role',
          'type' => 'select',
        ),
		'sponsor_type' =>
		array (
		  'allow_null' => 0,
		  'canonical_name' => 'sponsor_type',
		  'choices' =>
		  array (
			'organization' => 'Organisatie',
			'person' => 'Persoon',
		  ),
		  'default_value' => 'organization',
		  'key' => 'field_sponsor_type',
		  'label' => 'Sponsortype',
		  'name' => 'sponsor_type',
		  'required' => 1,
		  'return_format' => 'value',
		  'storage_name' => 'sponsor_type',
		  'type' => 'select',
		),
        'sponsit_contact_id' =>
        array (
          'canonical_name' => 'sponsit_contact_id',
		  'instructions' => 'Stabiele contact-ID voor de Sponsit-sync.',
          'key' => 'field_sponsor_sponsit_contact_id',
		  'label' => 'Sponsit contact-ID',
          'name' => 'sponsit_contact_id',
          'storage_name' => 'sponsit_contact_id',
          'type' => 'text',
        ),
        'sponsit_logo_id' =>
        array (
          'canonical_name' => 'sponsit_logo_id',
          'instructions' => 'Stabiele bestands-ID voor het door Sponsit geïmporteerde logo.',
          'key' => 'field_sponsor_sponsit_logo_id',
          'label' => 'Sponsit logo-ID',
          'name' => 'sponsit_logo_id',
          'readonly' => 1,
          'storage_name' => 'sponsit_logo_id',
          'type' => 'text',
        ),
        'website' =>
        array (
          'canonical_name' => 'website',
          'key' => 'field_sponsor_website',
          'label' => 'Website',
          'name' => 'website',
          'storage_name' => 'website',
          'type' => 'url',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_todo' => 
    array (
      'fields' => 
      array (
        'awaiting_since' => 
        array (
          'canonical_name' => 'awaiting_since',
          'display_format' => 'F j, Y g:i a',
          'instructions' => 'Timestamp when todo entered awaiting status',
          'key' => 'field_todo_awaiting_since',
          'label' => 'Awaiting Since',
          'name' => 'awaiting_since',
          'required' => 0,
          'return_format' => 'Y-m-d H:i:s',
          'storage_format' => 'Y-m-d H:i:s',
          'storage_name' => 'awaiting_since',
          'timezone' => 'site',
          'type' => 'date_time_picker',
          'wire_format' => 'Y-m-d\\TH:i:sP',
        ),
        'due_date' => 
        array (
          'canonical_name' => 'due_date',
          'display_format' => 'F j, Y',
          'instructions' => 'Optional due date for this todo',
          'key' => 'field_todo_due_date',
          'label' => 'Due Date',
          'name' => 'due_date',
          'required' => 0,
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'due_date',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'notes' => 
        array (
          'canonical_name' => 'notes',
          'instructions' => 'Additional notes or details for this todo',
          'key' => 'field_todo_notes',
          'label' => 'Notes',
          'media_upload' => 0,
          'name' => 'notes',
          'required' => 0,
          'storage_name' => 'notes',
          'tabs' => 'visual',
          'toolbar' => 'basic',
          'type' => 'wysiwyg',
        ),
        'related_persons' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'related_persons',
          'instructions' => 'Select the people this todo is related to',
          'key' => 'field_todo_related_person',
          'label' => 'Related People',
          'multiple' => 1,
          'name' => 'related_persons',
          'post_type' => 
          array (
            0 => 'person',
          ),
          'required' => 1,
          'return_format' => 'id',
          'storage_name' => 'related_persons',
          'type' => 'post_object',
        ),
      ),
      'kind' => 'post',
    ),
    'shift_template' => 
    array (
      'fields' => 
      array (
        'active_from' => 
        array (
          'canonical_name' => 'active_from',
          'display_format' => 'd F Y',
          'instructions' => 'Eerste datum waarop dit sjabloon inschrijftaken genereert.',
          'key' => 'field_shift_template_active_from',
          'label' => 'Actief vanaf',
          'name' => 'active_from',
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'active_from',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'active_until' => 
        array (
          'canonical_name' => 'active_until',
          'display_format' => 'd F Y',
          'instructions' => 'Laatste datum (inclusief). Leeg = doorlopend.',
          'key' => 'field_shift_template_active_until',
          'label' => 'Actief tot',
          'name' => 'active_until',
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'active_until',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'capacity' => 
        array (
          'canonical_name' => 'capacity',
          'instructions' => 'Overschrijft de standaard van de inschrijftaak. Leeg = gebruik de standaard.',
          'key' => 'field_shift_template_capacity',
          'label' => 'Capaciteit',
          'min' => 0,
          'name' => 'capacity',
          'step' => 1,
          'storage_name' => 'capacity',
          'type' => 'number',
        ),
        'day_of_week' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'day_of_week',
          'choices' => 
          array (
            1 => 'Maandag',
            2 => 'Dinsdag',
            3 => 'Woensdag',
            4 => 'Donderdag',
            5 => 'Vrijdag',
            6 => 'Zaterdag',
            7 => 'Zondag',
          ),
          'default_value' => '',
          'instructions' => 'Op welke dag valt de inschrijftaak?',
          'key' => 'field_shift_template_day_of_week',
          'label' => 'Dag van de week',
          'multiple' => 0,
          'name' => 'day_of_week',
          'required' => 1,
          'return_format' => 'value',
          'storage_name' => 'day_of_week',
          'type' => 'select',
          'ui' => 0,
        ),
        'dienst_type_id' => 
        array (
          'allow_null' => 0,
          'canonical_name' => 'dienst_type_id',
          'instructions' => 'Welke inschrijftaak rolt dit sjabloon uit?',
          'key' => 'field_shift_template_dienst_type',
          'label' => 'Inschrijftaak',
          'multiple' => 0,
          'name' => 'dienst_type_id',
          'post_type' => 
          array (
            0 => 'dienst_type',
          ),
          'required' => 1,
          'return_format' => 'id',
          'storage_name' => 'dienst_type_id',
          'type' => 'post_object',
          'ui' => 1,
        ),
        'end_time' => 
        array (
          'canonical_name' => 'end_time',
          'display_format' => 'H:i',
          'instructions' => 'Eindtijd van de inschrijftaak (HH:MM).',
          'key' => 'field_shift_template_end_time',
          'label' => 'Eindtijd',
          'name' => 'end_time',
          'required' => 1,
          'return_format' => 'H:i',
          'storage_format' => 'H:i:s',
          'storage_name' => 'end_time',
          'timezone' => 'site',
          'type' => 'time_picker',
          'wire_format' => 'H:i',
        ),
        'iva_waived' => 
        array (
          'canonical_name' => 'iva_waived',
          'default_value' => 0,
          'instructions' => 'Aanvinken als bij de uitgerolde inschrijftaken geen alcohol geschonken wordt (bv. zaterdagochtend voor 15:00). De expander zet dezelfde waarde op elke uitgerolde inschrijftaak. Heeft alleen effect als de inschrijftaak IVA vereist.',
          'key' => 'field_shift_template_iva_waived',
          'label' => 'IVA niet vereist voor deze sjabloon',
          'name' => 'iva_waived',
          'storage_name' => 'iva_waived',
          'type' => 'true_false',
          'ui' => 1,
        ),
        'notes' => 
        array (
          'canonical_name' => 'notes',
          'instructions' => 'Vrij toelichtingsveld voor admins (bv. "alleen bij thuiswedstrijden").',
          'key' => 'field_shift_template_notes',
          'label' => 'Notities',
          'name' => 'notes',
          'new_lines' => '',
          'rows' => 2,
          'storage_name' => 'notes',
          'type' => 'textarea',
        ),
        'start_time' => 
        array (
          'canonical_name' => 'start_time',
          'display_format' => 'H:i',
          'instructions' => 'Begintijd van de inschrijftaak (HH:MM).',
          'key' => 'field_shift_template_start_time',
          'label' => 'Starttijd',
          'name' => 'start_time',
          'required' => 1,
          'return_format' => 'H:i',
          'storage_format' => 'H:i:s',
          'storage_name' => 'start_time',
          'timezone' => 'site',
          'type' => 'time_picker',
          'wire_format' => 'H:i',
        ),
      ),
      'kind' => 'post',
    ),
    'taakuitleg' => 
    array (
      'fields' => 
      array (
        'dienst_types' => 
        array (
          'canonical_name' => 'dienst_types',
          'filters' => 
          array (
            0 => 'search',
          ),
          'instructions' => 'Bij welke inschrijftaken hoort deze uitleg? Eén uitleg mag aan meerdere inschrijftaken hangen.',
          'key' => 'field_taakuitleg_dienst_types',
          'label' => 'Inschrijftaken',
          'max' => 0,
          'min' => 0,
          'name' => 'dienst_types',
          'post_type' => 
          array (
            0 => 'dienst_type',
          ),
          'required' => 0,
          'return_format' => 'id',
          'storage_name' => 'dienst_types',
          'type' => 'relationship',
        ),
      ),
      'kind' => 'post',
    ),
    'team' => 
    array (
      'fields' => 
      array (
        'activiteit' => 
        array (
          'canonical_name' => 'activiteit',
          'key' => 'field_team_activiteit',
          'label' => 'Activiteit',
          'name' => 'activiteit',
          'readonly' => 1,
          'storage_name' => 'activiteit',
          'type' => 'text',
        ),
        'contact_info' => 
        array (
          'button_label' => 'Add Contact Method',
          'canonical_name' => 'contact_info',
          'key' => 'field_team_contact_info',
          'label' => 'Contact Information',
          'layout' => 'table',
          'name' => 'contact_info',
          'storage_name' => 'contact_info',
          'sub_fields' => 
          array (
            'contact_label' => 
            array (
              'canonical_name' => 'contact_label',
              'key' => 'field_team_contact_label',
              'label' => 'Label',
              'name' => 'contact_label',
              'placeholder' => 'e.g., HQ, Support',
              'storage_name' => 'contact_label',
              'type' => 'text',
            ),
            'contact_type' => 
            array (
              'canonical_name' => 'contact_type',
              'choices' => 
              array (
                'address' => 'Address',
                'email' => 'Email',
                'other' => 'Other',
                'phone' => 'Phone',
              ),
              'key' => 'field_team_contact_type',
              'label' => 'Type',
              'name' => 'contact_type',
              'storage_name' => 'contact_type',
              'type' => 'select',
            ),
            'contact_value' => 
            array (
              'canonical_name' => 'contact_value',
              'key' => 'field_team_contact_value',
              'label' => 'Value',
              'name' => 'contact_value',
              'storage_name' => 'contact_value',
              'type' => 'text',
            ),
          ),
          'type' => 'repeater',
        ),
        'gender' => 
        array (
          'canonical_name' => 'gender',
          'key' => 'field_team_gender',
          'label' => 'Gender',
          'name' => 'gender',
          'readonly' => 1,
          'storage_name' => 'gender',
          'type' => 'text',
        ),
        'kickoff_done_at' => 
        array (
          'canonical_name' => 'kickoff_done_at',
          'display_format' => 'd F Y',
          'instructions' => 'Datum waarop Guido (of bestuur) het vrijwilligersbeleid heeft besproken met dit team.',
          'key' => 'field_team_kickoff_done_at',
          'label' => 'Kickoff afgerond op',
          'name' => 'kickoff_done_at',
          'return_format' => 'Y-m-d',
          'storage_format' => 'Ymd',
          'storage_name' => 'kickoff_done_at',
          'timezone' => 'date_only',
          'type' => 'date_picker',
          'wire_format' => 'Y-m-d',
        ),
        'kickoff_notes' => 
        array (
          'canonical_name' => 'kickoff_notes',
          'instructions' => 'Opmerkingen uit het gesprek (acties, openstaande vragen).',
          'key' => 'field_team_kickoff_notes',
          'label' => 'Notities kickoff',
          'name' => 'kickoff_notes',
          'new_lines' => '',
          'rows' => 3,
          'storage_name' => 'kickoff_notes',
          'type' => 'textarea',
        ),
        'publicteamid' => 
        array (
          'canonical_name' => 'publicteamid',
          'key' => 'field_team_publicteamid',
          'label' => 'PublicTeamId',
          'name' => 'publicteamid',
          'readonly' => 1,
          'storage_name' => 'publicteamid',
          'type' => 'text',
        ),
        'website' => 
        array (
          'canonical_name' => 'website',
          'key' => 'field_team_website',
          'label' => 'Website',
          'name' => 'website',
          'storage_name' => 'website',
          'type' => 'url',
        ),
      ),
      'kind' => 'post',
    ),
    'rondo_comm_item' =>
    array (
      'fields' =>
      array (
        'newsletter_subject' => [ 'canonical_name' => 'newsletter_subject', 'key' => 'field_comm_newsletter_subject', 'label' => 'newsletter_subject', 'name' => 'newsletter_subject', 'storage_name' => 'newsletter_subject', 'type' => 'text' ],
        'newsletter_preheader' => [ 'canonical_name' => 'newsletter_preheader', 'key' => 'field_comm_newsletter_preheader', 'label' => 'newsletter_preheader', 'name' => 'newsletter_preheader', 'storage_name' => 'newsletter_preheader', 'type' => 'text' ],
        'newsletter_heading' => [ 'canonical_name' => 'newsletter_heading', 'key' => 'field_comm_newsletter_heading', 'label' => 'newsletter_heading', 'name' => 'newsletter_heading', 'storage_name' => 'newsletter_heading', 'type' => 'text' ],
        'newsletter_body' => [ 'canonical_name' => 'newsletter_body', 'key' => 'field_comm_newsletter_body', 'label' => 'newsletter_body', 'name' => 'newsletter_body', 'storage_name' => 'newsletter_body', 'type' => 'wysiwyg' ],
        'newsletter_audiences' => [ 'canonical_name' => 'newsletter_audiences', 'key' => 'field_comm_newsletter_audiences', 'label' => 'Nieuwsbriefdoelgroepen', 'name' => 'newsletter_audiences', 'storage_name' => 'newsletter_audiences', 'type' => 'repeater', 'sub_fields' => [
          'list_id' => [ 'canonical_name' => 'list_id', 'key' => 'field_comm_newsletter_audiences_list_id', 'label' => 'list_id', 'name' => 'list_id', 'storage_name' => 'list_id', 'type' => 'text' ],
          'segment_id' => [ 'canonical_name' => 'segment_id', 'key' => 'field_comm_newsletter_audiences_segment_id', 'label' => 'segment_id', 'name' => 'segment_id', 'storage_name' => 'segment_id', 'type' => 'text' ],
          'scope' => [ 'canonical_name' => 'scope', 'key' => 'field_comm_newsletter_audiences_scope', 'label' => 'scope', 'name' => 'scope', 'storage_name' => 'scope', 'type' => 'text' ],
        ] ],
        'description' => array ( 'canonical_name' => 'description', 'key' => 'field_comm_description', 'label' => 'Beschrijving', 'name' => 'description', 'storage_name' => 'description', 'type' => 'textarea' ),
        'channels' => [ 'canonical_name' => 'channels', 'name' => 'channels', 'storage_name' => 'channels', 'key' => 'field_comm_channels', 'label' => 'Kanalen', 'type' => 'repeater', 'sub_fields' => [
          'channel_id' => [ 'canonical_name' => 'channel_id', 'name' => 'channel_id', 'storage_name' => 'channel_id', 'key' => 'field_comm_channels_channel_id', 'label' => 'channel_id', 'type' => 'text' ],
          'actual_date' => [ 'canonical_name' => 'actual_date', 'name' => 'actual_date', 'storage_name' => 'actual_date', 'key' => 'field_comm_channels_actual_date', 'label' => 'Afgehandeld op', 'type' => 'date_picker', 'return_format' => 'Y-m-d', 'storage_format' => 'Y-m-d', 'timezone' => 'date_only', 'wire_format' => 'Y-m-d' ],
          'completed_by' => [ 'canonical_name' => 'completed_by', 'name' => 'completed_by', 'storage_name' => 'completed_by', 'key' => 'field_comm_channels_completed_by', 'label' => 'completed_by', 'type' => 'number' ],
          'published_url' => [ 'canonical_name' => 'published_url', 'name' => 'published_url', 'storage_name' => 'published_url', 'key' => 'field_comm_channels_published_url', 'label' => 'published_url', 'type' => 'url' ],
        ] ],
        'channel' => array ( 'canonical_name' => 'channel', 'choices' => array ( 'whatsapp' => 'WhatsApp', 'newsletter' => 'Nieuwsbrief', 'website' => 'Website' ), 'key' => 'field_comm_channel', 'label' => 'Kanaal', 'name' => 'channel', 'storage_name' => 'channel', 'type' => 'select' ),
        'google_docs_url' => array ( 'canonical_name' => 'google_docs_url', 'key' => 'field_comm_google_docs_url', 'label' => 'Google Docs-link', 'name' => 'google_docs_url', 'storage_name' => 'google_docs_url', 'type' => 'url' ),
        'audience' => array ( 'canonical_name' => 'audience', 'key' => 'field_comm_audience', 'label' => 'Doelgroep / bestemming', 'name' => 'audience', 'storage_name' => 'audience', 'type' => 'text' ),
        'planned_date' => array ( 'canonical_name' => 'planned_date', 'key' => 'field_comm_planned_date', 'label' => 'Geplande datum', 'name' => 'planned_date', 'return_format' => 'Y-m-d', 'storage_format' => 'Y-m-d', 'storage_name' => 'planned_date', 'timezone' => 'date_only', 'type' => 'date_picker', 'wire_format' => 'Y-m-d' ),
        'actual_date' => array ( 'canonical_name' => 'actual_date', 'key' => 'field_comm_actual_date', 'label' => 'Werkelijke datum', 'name' => 'actual_date', 'return_format' => 'Y-m-d', 'storage_format' => 'Y-m-d', 'storage_name' => 'actual_date', 'timezone' => 'date_only', 'type' => 'date_picker', 'wire_format' => 'Y-m-d' ),
        'published_url' => array ( 'canonical_name' => 'published_url', 'key' => 'field_comm_published_url', 'label' => 'Gepubliceerde link', 'name' => 'published_url', 'storage_name' => 'published_url', 'type' => 'url' ),
        'assignee_id' => array ( 'canonical_name' => 'assignee_id', 'key' => 'field_comm_assignee_id', 'label' => 'Verantwoordelijke', 'name' => 'assignee_id', 'storage_name' => 'assignee_id', 'type' => 'number' ),
        'status' => array ( 'canonical_name' => 'status', 'choices' => array ( 'concept' => 'Concept', 'preparing' => 'In voorbereiding', 'ready' => 'Klaar', 'sent' => 'Verstuurd / gepubliceerd', 'skipped' => 'Overgeslagen', 'cancelled' => 'Geannuleerd', 'paused' => 'Gepauzeerd' ), 'key' => 'field_comm_status', 'label' => 'Status', 'name' => 'status', 'storage_name' => 'status', 'type' => 'select' ),
        'series_id' => array ( 'canonical_name' => 'series_id', 'key' => 'field_comm_series_id', 'label' => 'Reeks', 'name' => 'series_id', 'storage_name' => 'series_id', 'type' => 'number' ),
        'occurrence_key' => array ( 'canonical_name' => 'occurrence_key', 'key' => 'field_comm_occurrence_key', 'label' => 'Herhalingssleutel', 'name' => 'occurrence_key', 'storage_name' => 'occurrence_key', 'type' => 'text' ),
      ),
      'kind' => 'post',
    ),
    'rondo_comm_series' =>
    array (
      'fields' =>
      array (
        'recurrence' => array ( 'canonical_name' => 'recurrence', 'choices' => array ( 'monthly' => 'Maandelijks', 'yearly' => 'Jaarlijks' ), 'key' => 'field_comm_series_recurrence', 'label' => 'Herhaling', 'name' => 'recurrence', 'storage_name' => 'recurrence', 'type' => 'select' ),
        'start_date' => array ( 'canonical_name' => 'start_date', 'key' => 'field_comm_series_start', 'label' => 'Startdatum', 'name' => 'start_date', 'return_format' => 'Y-m-d', 'storage_format' => 'Y-m-d', 'storage_name' => 'start_date', 'timezone' => 'date_only', 'type' => 'date_picker', 'wire_format' => 'Y-m-d' ),
        'end_date' => array ( 'canonical_name' => 'end_date', 'key' => 'field_comm_series_end', 'label' => 'Einddatum', 'name' => 'end_date', 'return_format' => 'Y-m-d', 'storage_format' => 'Y-m-d', 'storage_name' => 'end_date', 'timezone' => 'date_only', 'type' => 'date_picker', 'wire_format' => 'Y-m-d' ),
        'series_status' => array ( 'canonical_name' => 'series_status', 'choices' => array ( 'active' => 'Actief', 'paused' => 'Gepauzeerd', 'ended' => 'Beëindigd' ), 'key' => 'field_comm_series_status', 'label' => 'Reeksstatus', 'name' => 'series_status', 'storage_name' => 'series_status', 'type' => 'select' ),
        'description' => array ( 'canonical_name' => 'description', 'key' => 'field_comm_series_description', 'label' => 'Beschrijving', 'name' => 'description', 'storage_name' => 'description', 'type' => 'textarea' ),
        'channels' => [ 'canonical_name' => 'channels', 'name' => 'channels', 'storage_name' => 'channels', 'key' => 'field_comm_series_channels', 'label' => 'Kanalen', 'type' => 'repeater', 'sub_fields' => [
          'channel_id' => [ 'canonical_name' => 'channel_id', 'name' => 'channel_id', 'storage_name' => 'channel_id', 'key' => 'field_comm_series_channels_channel_id', 'label' => 'channel_id', 'type' => 'text' ],
        ] ],
        'channel' => array ( 'canonical_name' => 'channel', 'choices' => array ( 'whatsapp' => 'WhatsApp', 'newsletter' => 'Nieuwsbrief', 'website' => 'Website' ), 'key' => 'field_comm_series_channel', 'label' => 'Kanaal', 'name' => 'channel', 'storage_name' => 'channel', 'type' => 'select' ),
        'google_docs_url' => array ( 'canonical_name' => 'google_docs_url', 'key' => 'field_comm_series_google_docs_url', 'label' => 'Google Docs-link', 'name' => 'google_docs_url', 'storage_name' => 'google_docs_url', 'type' => 'url' ),
        'audience' => array ( 'canonical_name' => 'audience', 'key' => 'field_comm_series_audience', 'label' => 'Doelgroep / bestemming', 'name' => 'audience', 'storage_name' => 'audience', 'type' => 'text' ),
        'assignee_id' => array ( 'canonical_name' => 'assignee_id', 'key' => 'field_comm_series_assignee_id', 'label' => 'Verantwoordelijke', 'name' => 'assignee_id', 'storage_name' => 'assignee_id', 'type' => 'number' ),
      ),
      'kind' => 'post',
    ),
  ),
  'schema_version' => 1,
  'reserved_exceptions' => 
  array (
    'dienst_shift' => 
    array (
      0 => 'status',
    ),
    'rondo_feedback' => 
    array (
      0 => 'status',
    ),
    'rondo_invoice' => 
    array (
      0 => 'status',
    ),
    'rondo_room_booking' =>
    array (
      0 => 'status',
    ),
    'rondo_comm_item' =>
    array (
      0 => 'status',
    ),
  ),
  'reserved_top_level' => 
  array (
    0 => 'id',
    1 => 'title',
    2 => 'slug',
    3 => 'status',
    4 => 'type',
    5 => 'author',
    6 => 'date',
    7 => 'date_gmt',
    8 => 'modified',
    9 => 'modified_gmt',
    10 => 'link',
    11 => 'featured_media',
    12 => 'template',
    13 => 'meta',
    14 => 'acf',
    15 => 'fields',
    16 => '_links',
    17 => '_embedded',
  ),
  'version' => 1,
);

$agreement_children = [];
foreach ( [ 'team_id' => 'number', 'valid_from' => 'date_picker', 'valid_until' => 'date_picker', 'payment_route' => 'text', 'nmbrs_employee_number' => 'text', 'nmbrs_name' => 'text' ] as $name => $type ) {
    $agreement_children[$name] = [ 'canonical_name' => $name, 'storage_name' => $name, 'name' => $name, 'key' => 'field_match_agreement_' . $name, 'label' => $name, 'type' => $type ];
}
$config['contexts']['person']['fields']['match_compensation_agreements'] = [
    'canonical_name' => 'match_compensation_agreements', 'storage_name' => 'match_compensation_agreements', 'name' => 'match_compensation_agreements',
    'key' => 'field_person_match_compensation_agreements', 'label' => 'Afspraken wedstrijdvergoedingen', 'type' => 'repeater', 'read_only' => true, 'sub_fields' => $agreement_children,
];

$role_engagement_children = [];
foreach ( [ 'role_key', 'engagement_type' ] as $name ) {
    $role_engagement_children[$name] = [ 'canonical_name' => $name, 'storage_name' => $name, 'name' => $name, 'key' => 'field_role_engagement_' . $name, 'label' => $name, 'type' => 'text' ];
}
$config['contexts']['person']['fields']['role_engagements'] = [
    'canonical_name' => 'role_engagements', 'storage_name' => 'role_engagements', 'name' => 'role_engagements',
    'key' => 'field_person_role_engagements', 'label' => 'Indeling per functie', 'type' => 'repeater', 'read_only' => true, 'sub_fields' => $role_engagement_children,
];

$config['contexts'] = array_merge( $config['contexts'], require __DIR__ . '/match-compensation-fields.php' );
$config['contexts'] = array_merge( $config['contexts'], require __DIR__ . '/kantine-margin-fields.php' );
$config['contexts'] = array_merge( $config['contexts'], require __DIR__ . '/survey-analysis-fields.php' );
$config['contexts'] = array_merge( $config['contexts'], require __DIR__ . '/ticket-fields.php' );
return $config;

<?php
/**
 * Awards entries: the season dates, the rules the entry form enforces and the wording of its fields.
 *
 * The dates and the people who get entry notices can also be changed in wp-admin (Awards entries > Settings), which
 * wins over what is here. The categories themselves (names, streams, guidance) come from data/categories.php.
 *
 * Times are Sydney time. Entries open Monday 1 February 2027 and close Wednesday 31 March 2027, 11:59 pm AEDT.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(

	// When members can enter. Staff can make test entries at any time.
	'open'  => '2027-02-01 00:00',
	'close' => '2027-03-31 23:59',

	// Projects must be completed within the eligibility period (T&Cs). Leave blank until ATFA confirms the dates:
	// with both set, an entry completed outside them is flagged for review (it is not blocked).
	'period_from' => '',
	'period_to'   => '',

	// Entries per business in each category. Any login at a member business can enter (Nick, 4 Dec 2026); the limit
	// counts across the business, and the staff list flags businesses with more than one entry.
	'per_category' => 3,

	// Who gets an email for every entry submitted (comma separated), and the reply-to on the entrant's confirmation.
	'notify'   => 'nick@atfa.com.au',
	'reply_to' => 'admin@atfa.com.au',

	// The awards entry terms and conditions the declarations point to.
	'terms_url' => 'https://www.atfa.com.au/terms-conditions/',

	// Photos for project entries, by stream. Supporting files for Excellence nominations.
	'photos' => array(
		'member' => array( 'min' => 5, 'max' => 10 ),
		'panel'  => array( 'min' => 8, 'max' => 15 ),
	),
	'files'  => array( 'min' => 1, 'max' => 10, 'mb' => 20 ),

	// Entry numbers: a code per category, then the year and a running number (RTG-27-014). Test entries made by staff
	// get TEST- in front and their own numbers.
	'codes' => array(
		'res-tg'      => 'RTG',
		'com-tg'      => 'CTG',
		'stair'       => 'STR',
		'res-pre'     => 'RPH',
		'com-pre'     => 'CPH',
		'deck'        => 'DEC',
		'parquetry'   => 'PAR',
		'design'      => 'DSN',
		'avant'       => 'AVG',
		'recycled'    => 'REC',
		'sanded'      => 'SAN',
		'technical'   => 'TEC',
		'apprentice'  => 'APP',
		'employee'    => 'EMP',
		'contractor'  => 'CON',
		'retailer'    => 'RET',
		'distributor' => 'DIS',
		'innovation'  => 'INN',
	),
	'year' => '27',

	// Short names for the category list on phones.
	'short' => array(
		'res-tg'    => 'Residential T&G Timber Floor',
		'com-tg'    => 'Commercial / Industrial T&G Floor',
		'res-pre'   => 'Residential Prefinished & Hybrid',
		'com-pre'   => 'Commercial Prefinished & Hybrid',
		'technical' => 'Technical System / Complex Install',
	),

	// Excellence nominations: who or what is being nominated, per category.
	'nominee' => array(
		'apprentice'  => array( 'label' => 'Apprentice or trainee\'s name', 'role' => 'Apprenticeship or traineeship, and year', 'role_eg' => 'e.g. 3rd-year floor finishing apprentice' ),
		'employee'    => array( 'label' => 'Employee\'s name', 'role' => 'Their role', 'role_eg' => 'e.g. Installation team leader' ),
		'contractor'  => array( 'label' => 'The contracting business', 'role' => 'Where it works and what it does', 'role_eg' => 'e.g. Residential and commercial installs, Sydney' ),
		'retailer'    => array( 'label' => 'The store or showroom', 'role' => 'Where it is', 'role_eg' => 'e.g. Brookvale NSW' ),
		'distributor' => array( 'label' => 'The distributor or supplier', 'role' => 'What it supplies', 'role_eg' => 'e.g. Engineered flooring and finishes, Australia wide' ),
		'innovation'  => array( 'label' => 'The product, system or innovation', 'role' => 'Who makes it', 'role_eg' => 'e.g. Developed and made by us in Melbourne' ),
	),

	// Words that suggest a school or learning environment, which member-voted categories can't take. A match flags the
	// entry for ATFA to check; it doesn't block it.
	'school_words' => array( 'school', 'tafe', 'university', 'college', 'campus', 'classroom', 'kindergarten', 'kindy', 'childcare', 'child care', 'early learning', 'learning centre', 'learning center', 'preschool', 'pre-school', 'academy', 'training centre', 'lecture' ),
);

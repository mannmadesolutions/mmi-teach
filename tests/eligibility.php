<?php
/**
 * Eligibility and checklist checks over every open posting × every sample persona.
 * Run: wp eval-file wp-content/plugins/mmi-teach/tests/eligibility.php
 * Exits non-zero on any failure.
 */

use MMI_Teach\Checklist;
use MMI_Teach\Eligibility;
use MMI_Teach\Plugin;
use MMI_Teach\Profile;
use MMI_Teach\Rules;
use MMI_Teach\Store;

$fail = 0;
$ok   = static function ( bool $cond, string $what ) use ( &$fail ) {
	if ( ! $cond ) {
		++$fail;
		WP_CLI::warning( 'FAIL: ' . $what );
	}
};

/* ---------- data files ---------- */
$items = Rules::items();
$ok( count( $items ) >= 20, 'rules.json has its items' );
foreach ( $items as $id => $item ) {
	foreach ( array( 'kind', 'group', 'title', 'why', 'roles', 'blocks', 'time', 'cost', 'proof', 'collect', 'source', 'verified_on', 'confidence' ) as $key ) {
		$ok( isset( $item[ $key ] ), "rules.json $id has $key" );
	}
	$ok( isset( Rules::groups()[ $item['group'] ?? '' ] ), "rules.json $id group is known" );
	$ok( str_starts_with( (string) ( $item['source'] ?? '' ), 'https://' ), "rules.json $id has a public https source" );
	foreach ( (array) ( $item['after'] ?? array() ) as $dep ) {
		$ok( isset( $items[ $dep ] ), "rules.json $id depends on known item $dep" );
	}
}

/* ---------- fixed cases ---------- */
$base = array( 'edu' => 'high_school', 'cred' => 'none', 'areas' => array(), 'epp' => 0, 'age' => '20', 'outside_wi' => 0, 'roles' => array( 'teacher', 'substitute', 'aide' ) );
$sub  = array( 'role' => 'substitute', 'sub_kind' => 'daily', 'employer' => 'Test District', 'title' => 'Substitute Teacher', 'sector' => 'public', 'degree' => 'associate', 'degree_basis' => 'rule', 'degree_note' => '', 'licenses' => array(), 'license_basis' => 'inferred' );
$case = static function ( array $p, array $job ) {
	return Eligibility::for_job( $job, Profile::sanitize( $p ), array() );
};

$r = $case( $base, $sub );
$ok( 'later' === $r['status'] && in_array( 'associate_degree', $r['gaps'], true ), 'HS diploma → daily sub is later, needs associate' );
$ok( (bool) preg_grep( '/aide/i', $r['reasons'] ), 'HS diploma → daily sub names the aide alternative' );

$r = $case( array( 'edu' => 'associate' ) + $base, $sub );
$ok( 'steps' === $r['status'] && $r['can_apply'] && array( 'sub_training', 'sub_permit' ) === $r['gaps'], 'associate, no permit → steps: training then permit, can apply' );
$ok( $r['days'][0] >= 42 && $r['days'][1] <= 80 && 135 <= $r['cost'][0], 'training + permit time and cost add up' );

$r = $case( array( 'edu' => 'associate', 'outside_wi' => 1 ) + $base, $sub );
$ok( in_array( 'fingerprints', $r['gaps'], true ) && $r['days'][1] >= 84, 'lived outside WI → fingerprints added and time grows' );

$r = $case( array( 'edu' => 'some_college', 'epp' => 1 ) + $base, $sub );
$ok( 'steps' === $r['status'] && array( 'sub_permit' ) === $r['gaps'], 'teacher-prep student → permit without training' );

$r = $case( array( 'edu' => 'some_college', 'epp' => 1, 'age' => '18' ) + $base, $sub );
$ok( 'later' === $r['status'], 'teacher-prep student under 20 → later' );

$r = $case( array( 'edu' => 'associate', 'cred' => 'permit' ) + $base, $sub );
$ok( 'now' === $r['status'] && ! $r['gaps'], 'permit holder → daily sub now' );

$r = $case( array( 'edu' => 'associate', 'cred' => 'permit' ) + $base, array( 'degree' => 'bachelor', 'employer' => 'Milwaukee Public Schools' ) + $sub );
$ok( 'later' === $r['status'] && in_array( 'bachelor_degree', $r['gaps'], true ), 'associate + permit → MPS (bachelor) is later' );

$r = $case( array( 'edu' => 'associate', 'cred' => 'permit' ) + $base, array( 'sub_kind' => 'long_term' ) + $sub );
$ok( 'check' === $r['status'] && $r['can_apply'], 'permit holder → long-term sub is check (45 days)' );

$r = $case( array( 'edu' => 'master', 'cred' => 'expired', 'areas' => array( 'math' ) ) + $base, $sub );
$ok( 'steps' === $r['status'] && array( 'long_term_license' ) === $r['gaps'], 'retired teacher → long-term sub license' );

$teach = array( 'role' => 'teacher', 'sub_kind' => '', 'degree' => 'bachelor', 'licenses' => array( array( 'key' => 'math', 'category' => 'subject', 'short' => 'Mathematics', 'title' => 'Mathematics' ) ), 'license_basis' => 'posted' ) + $sub;
$r = $case( array( 'edu' => 'bachelor', 'cred' => 'wi_license', 'areas' => array( 'math' ) ) + $base, $teach );
$ok( 'now' === $r['status'], 'math license → math job now' );
$r = $case( array( 'edu' => 'bachelor', 'cred' => 'wi_license', 'areas' => array( 'art' ) ) + $base, $teach );
$ok( 'later' === $r['status'], 'art license → posted math job is later' );
$r = $case( array( 'edu' => 'bachelor', 'cred' => 'wi_license', 'areas' => array( 'art' ) ) + $base, array( 'license_basis' => 'inferred' ) + $teach );
$ok( 'check' === $r['status'], 'art license → inferred math job is check' );
$r = $case( array( 'edu' => 'bachelor' ) + $base, $teach );
$ok( 'check' === $r['status'] && in_array( 'stipulations', $r['maybe'], true ), 'bachelor, no license → teacher job check with stipulations' );
$r = $case( array( 'edu' => 'bachelor' ) + $base, array( 'sector' => 'private' ) + $teach );
$ok( 'check' === $r['status'], 'bachelor → private school check' );
$r = $case( array( 'edu' => 'associate' ) + $base, $teach );
$ok( 'later' === $r['status'] && (bool) preg_grep( '/substitute/i', $r['reasons'] ), 'associate → teacher later, suggests subbing' );
$r = $case( array( 'edu' => 'bachelor', 'cred' => 'oos', 'areas' => array( 'math' ), 'outside_wi' => 1 ) + $base, $teach );
$ok( 'steps' === $r['status'] && array( 'oos_license', 'fingerprints' ) === $r['gaps'], 'out-of-state → out-of-state application + fingerprints' );
$r = $case( array( 'edu' => 'bachelor', 'cred' => 'expired', 'areas' => array( 'math' ) ) + $base, $teach );
$ok( 'steps' === $r['status'] && array( 'license_reissue' ) === $r['gaps'], 'lapsed license → reissued provisional license for teaching' );
$r = $case( array( 'edu' => 'associate', 'cred' => 'permit_expired' ) + $base, $sub );
$ok( 'steps' === $r['status'] && array( 'sub_permit' ) === $r['gaps'] && $r['can_apply'], 'expired permit → apply again, no new course' );
$r = $case( array( 'edu' => 'bachelor', 'cred' => 'permit_expired' ) + $base, array( 'sub_kind' => 'long_term' ) + $sub );
$ok( ! in_array( 'sub_training', $r['gaps'], true ), 'expired permit → long-term sub needs no new course' );
$ok( isset( Profile::CRED['permit_expired'] ) && 'permit_expired' === Profile::sanitize( array( 'cred' => 'permit_expired' ) )['cred'], 'expired permit is an answer' );

$aide = array( 'role' => 'aide', 'sub_kind' => '', 'degree' => 'high_school', 'licenses' => array() ) + $sub;
$r = $case( array( 'edu' => 'none' ) + $base, $aide );
$ok( 'later' === $r['status'] && array( 'high_school' ) === $r['gaps'], 'no diploma → aide later' );
$r = $case( $base, $aide );
$ok( 'check' === $r['status'] && in_array( 'title1_para', $r['maybe'], true ), 'HS diploma → public aide check (Title I)' );
$r = $case( array( 'edu' => 'associate' ) + $base, $aide );
$ok( 'now' === $r['status'], 'associate → public aide now' );
$r = $case( array( 'edu' => 'associate' ) + $base, array( 'licenses' => array( array( 'key' => 'sepa', 'category' => 'aide' ) ) ) + $aide );
$ok( 'steps' === $r['status'] && array( 'sepa_license' ) === $r['gaps'] && $r['can_apply'], 'special-ed aide → program aide license, can apply' );
$r = $case( array( 'age' => 'u18' ) + $base, $aide );
$ok( 'later' === $r['status'], 'under 18 → later' );

// A done credential on the checklist counts.
$r = Eligibility::for_job( $sub, Profile::sanitize( array( 'edu' => 'associate' ) + $base ), array( 'sub_training' => array( 'done', '2026-11-01', '', '' ), 'sub_permit' => array( 'done', '2026-11-20', '2029-11-20', 'dpi' ) ) );
$ok( 'now' === $r['status'], 'permit ticked done → now' );
// An expired one doesn't.
$r = Eligibility::for_job( $sub, Profile::sanitize( array( 'edu' => 'associate' ) + $base ), array( 'sub_training' => array( 'done', '2020-01-01', '', '' ), 'sub_permit' => array( 'done', '2020-01-01', '2023-01-01', 'dpi' ) ) );
$ok( 'steps' === $r['status'] && array( 'sub_permit' ) === $r['gaps'], 'expired permit → steps again' );

/* ---------- school staff ---------- */
$C = '\MMI_Teach\Classifier';
$ok( 'staff' === $C::role( 'Technology Specialist', 'Computer Support', '' ), 'WECAN Computer Support → school staff' );
$ok( 'staff' === $C::role( 'Substitute Custodian', 'Custodial/Maintenance', 'daily' ), 'substitute custodian is staff, not a substitute teacher' );
$ok( 'staff' === $C::role( 'Bus Aide', 'Assistant/Aide', '' ), 'WECAN bus aide → school staff' );
$ok( 'aide' === $C::role( 'Special Education Paraprofessional', 'Assistant/Aide', '' ), 'paraprofessional stays an aide' );
$ok( 'aide' === $C::role( '26-27 Classroom 4K EA - AM (54%)', 'Assistant/Aide', '' ) && 'aide' === $C::role( 'Educational Support - Title I', 'Assistant/Aide', '' ) && 'aide' === $C::role( 'Special Education 1:1', 'Assistant/Aide', '' ), 'WECAN aides named EA, educational support or 1:1 are aides' );
$ok( 'staff' === $C::role( 'Recess Monitor', 'Assistant/Aide', '' ), 'recess monitor is staff' );
$ok( 'teacher' === $C::role( 'Early Head Start Teacher', 'Other', '' ) && 'staff' === $C::role( 'Water Aerobics Instructor', 'Other', '' ), 'WECAN Other: teaching titles teach, recreation instructors don’t' );
$ok( 'teacher' === $C::role( 'Grade 3 Teacher', 'Teacher', '' ) && 'substitute' === $C::role( 'Daily Substitute Teacher', 'Substitute Teachers', 'daily' ), 'teaching types unchanged' );
$ok( 'Technology' === $C::staff_area( 'staff', 'Technology Specialist', 'Computer Support' ), 'staff area from the WECAN type' );
$ok( 'Transportation' === $C::staff_area( 'staff', 'Bus Aide', 'Assistant/Aide' ), 'bus aide area from its title' );
$ok( '' === $C::staff_area( 'teacher', 'Grade 3 Teacher', 'Teacher' ), 'no staff area for teachers' );
$B = '\MMI_Teach\Sources\Board';
$ok( 'Food Service' === $B::staff_type( 'Food Service Assistant Cook' ), 'board title: assistant cook → food service' );
$ok( 'Clerical' === $B::staff_type( 'Parish Administrative Assistant' ), 'board title: administrative assistant → clerical, not administrator' );
$ok( 'Coach' === $B::staff_type( 'Head Men’s Varsity Lacrosse Coach' ), 'board title: lacrosse coach → coach' );
$ok( 'Administrator' === $B::staff_type( 'Elementary School Principal' ), 'board title: principal → administrator' );
$ok( 'staff' === $B::role( 'Custodian' ) && 'teacher' === $B::role( 'Math Teacher' ) && 'aide' === $B::role( 'Paraprofessional' ), 'board roles: staff, teacher, aide' );
$ok( 'teacher' === $B::role( '4th Grade' ) && 'teacher' === $B::role( 'Long-Term Substitute' ) && 'teacher' === $B::role( 'Library Media Specialist' ), 'board titles naming only a grade, a long-term sub or a library media specialist are teaching' );
$ok( 'staff' === $B::role( 'Substitute Custodian' ) && 'teacher' === $B::role( 'Daily Substitute' ), 'a substitute is a teacher unless the title names other work' );
$ok( 'aide' === $B::role( 'Assistant Teacher' ) && 'staff' === $B::role( 'Assistant Teacher-Extended Care Program' ), 'assistant teacher is an aide, except in extended care' );
$ok( 'Recreation & child care' === $C::staff_area( 'staff', 'Director of Extended Care School Program-Mother of Good Counsel', '' ), 'employer name "Counsel" is not a counselor' );
$ok( $B::not_a_job( 'General Job Application.' ) && $B::not_a_job( 'Student Teacher/Clinical Placement' ) && ! $B::not_a_job( 'Custodian' ), 'general applications and student-teaching placements are not jobs' );

$staff = array( 'role' => 'staff', 'sub_kind' => '', 'title' => 'Custodian', 'degree' => '', 'degree_basis' => '', 'licenses' => array(), 'license_basis' => 'none' ) + $sub;
$r     = Eligibility::for_job( $staff, Profile::sanitize( $base ), array() );
$ok( 'posting' === $r['status'] && ! $r['can_apply'] && ! $r['gaps'] && '' === $r['summary'], 'staff job with no stated requirement → read the posting, not counted as can apply' );
$r = Eligibility::for_job( array( 'degree' => 'bachelor', 'degree_basis' => 'posted' ) + $staff, Profile::sanitize( $base ), array() );
$ok( 'later' === $r['status'] && array( 'bachelor_degree' ) === $r['gaps'], 'staff job posting a bachelor’s → later for a diploma holder' );
$r = Eligibility::for_job( array( 'degree' => 'bachelor', 'degree_basis' => 'posted' ) + $staff, Profile::sanitize( array( 'edu' => 'bachelor' ) + $base ), array() );
$ok( 'posting' === $r['status'], 'staff job posting a bachelor’s → read the posting for a graduate' );
$rows = Eligibility::needs( $staff, Profile::sanitize( $base ), array() );
$ok( array( 'license' ) === array_column( $rows, 'id' ) && 'unknown' === $rows[0]['state'], 'staff requirement list: no invented degree, one see-the-posting row' );
$ids = array_column( Checklist::rows( Profile::sanitize( $base ), $staff, array() ), 'id' );
$ok( in_array( 'tb_screen', $ids, true ) && in_array( 'mandated_reporter', $ids, true ) && in_array( 'i9', $ids, true ), 'staff checklist has TB, mandated reporter and I-9' );
$ok( ! array_intersect( array( 'sub_permit', 'teaching_license', 'transcript', 'fingerprints', 'sub_training' ), $ids ), 'staff checklist has no teaching credentials' );
$req = \MMI_Teach\Requirements::for_posting( array( 'title' => 'Custodian', 'employer' => 'Test District', 'position_type' => 'Custodial/Maintenance', 'role' => 'staff', 'sub_kind' => '', 'subject' => 'Other / General', 'grade_band' => 'Unspecified', 'req_text' => '' ), array() );
$ok( '' === $req['degree'] && ! $req['licenses'] && ! $req['routes'], 'staff requirements: nothing inferred' );

/* ---------- checklist ---------- */
$rows = Checklist::rows( Profile::sanitize( array( 'edu' => 'associate' ) + $base ), $sub, array() );
$ids  = array_column( $rows, 'id' );
$ok( in_array( 'sub_permit', $ids, true ) && in_array( 'tb_screen', $ids, true ) && in_array( 'i9', $ids, true ), 'sub checklist has permit, TB and I-9' );
$ok( array_search( 'sub_permit', $ids, true ) < array_search( 'tb_screen', $ids, true ), 'credentials come first' );
$ok( ! in_array( 'drug_test', $ids, true ), 'MPS-only step stays off other employers' );
$mps = array_column( Checklist::rows( Profile::sanitize( array( 'edu' => 'bachelor' ) + $base ), array( 'employer' => 'Milwaukee Public Schools', 'degree' => 'bachelor' ) + $sub, array() ), 'id' );
$ok( in_array( 'drug_test', $mps, true ), 'MPS checklist adds the drug test' );
$i9 = Checklist::row( 'i9', array() );
$ok( str_contains( $i9['never'], 'Never email or upload' ), 'I-9 row warns against sending ID' );
$held = Checklist::rows( Profile::sanitize( array( 'edu' => 'associate', 'cred' => 'permit', 'roles' => array( 'substitute' ) ) + $base ), null, array() );
$ok( 'held' === ( array_column( $held, 'state', 'id' )['sub_permit'] ?? '' ), 'held permit shows as held' );

/* ---------- DPI lookup parser (anonymized saved pages) ---------- */
$fx   = static fn( string $name ) => (string) file_get_contents( __DIR__ . '/fixtures/dpi/' . $name . '.html' );
$dpi  = static fn( string $name ) => \MMI_Teach\Dpi_Lookup::interpret( \MMI_Teach\Dpi_Lookup::parse_details( $fx( $name ) ), '2026-11-26' );
$list = \MMI_Teach\Dpi_Lookup::parse_matches( $fx( 'results' ) );
$ok( count( $list ) >= 10 && 900000 === $list[0][0] && str_starts_with( $list[0][1], 'Sample' ), 'DPI results: file numbers and names parsed' );
$r = $dpi( 'lifetime-valid' );
$ok( 'wi_license' === $r['cred'] && in_array( 'business_ed', $r['areas'], true ) && 'bachelor' === $r['edu_min'], 'DPI: valid lifetime license → WI license, business ed' );
$ok( 'valid' === $r['rows'][0]['state'], 'DPI: current license listed first' );
$r = $dpi( 'sub5-valid' );
$ok( 'long_term' === $r['cred'] && in_array( 'social_studies', $r['areas'], true ), 'DPI: substitute 5-year stage → five-year substitute license' );
$r = $dpi( 'permit-expired' );
$ok( 'permit_expired' === $r['cred'] && ! $r['areas'], 'DPI: expired T910 → expired permit' );
$r = $dpi( 'invalid-lifetime' );
$ok( 'expired' === $r['cred'] && in_array( 'social_studies', $r['areas'], true ), 'DPI: invalid lifetime license → expired teaching license' );
$ok( ! preg_grep( '/Ask DPI/', $r['notes'] ), 'DPI: "License Invalid" is not flagged as a problem' );
$r = $dpi( 'aide-valid' );
$ok( 'sepa' === $r['cred'], 'DPI: aide license → program aide' );
$r = $dpi( 'admin-and-teaching' );
$ok( 'expired' === $r['cred'] && 'Teaching license' === substr( $r['rows'][0]['title'], 0, 16 ), 'DPI: teaching rows shown before administrator rows' );
$ok( 'none' === \MMI_Teach\Dpi_Lookup::interpret( array( 'licenses' => array() ) )['cred'], 'DPI: empty record → none' );

/* ---------- every open posting × every persona ---------- */
$rows   = Store::open_rows( array_keys( Plugin::COUNTIES ) );
$matrix = array();
foreach ( Profile::personas() as $key => $persona ) {
	$p     = Profile::sanitize( $persona['profile'] );
	$count = array_fill_keys( array( 'now', 'check', 'steps', 'later', 'posting' ), 0 );
	$apply = 0;
	foreach ( $rows as $row ) {
		$r = Eligibility::for_job( Eligibility::job_from_row( $row ), $p, array() );
		$ok( isset( $count[ $r['status'] ] ), "$key / {$row['id']}: known status" );
		$ok( (bool) $r['reasons'], "$key / {$row['id']}: has reasons" );
		$ok( ( '' !== $r['summary'] ) === ( $r['gaps'] && 'now' !== $r['status'] ), "$key / {$row['id']}: summary only when something is missing" );
		$ok( ! preg_match( '/\$[\d,]{5,}/', $r['summary'] ), "$key / {$row['id']}: no tuition-sized totals in the summary" );
		foreach ( $r['gaps'] as $gap ) {
			$ok( null !== Rules::item( $gap ), "$key / {$row['id']}: gap $gap exists in rules.json" );
		}
		++$count[ $r['status'] ];
		$apply += $r['can_apply'] ? 1 : 0;
	}
	$matrix[ $key ] = $count + array( 'can apply' => $apply );
	$paths = Eligibility::paths( $p, array() );
	$ok( (bool) array_filter( $paths, static fn( $x ) => 'later' !== $x['status'] ) || $apply > 0, "$key has a role open today or a path in weeks" );
}
WP_CLI\Utils\format_items( 'table', array_map( static fn( $k, $v ) => array( 'persona' => $k ) + $v, array_keys( $matrix ), $matrix ), array( 'persona', 'now', 'check', 'steps', 'later', 'posting', 'can apply' ) );
WP_CLI::log( count( $rows ) . ' open postings checked.' );

if ( $fail ) {
	WP_CLI::error( "$fail check(s) failed." );
}
WP_CLI::success( 'All eligibility and checklist checks passed.' );

<?php
namespace MMI_Teach;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts a posting into one subject area and one grade band from its title, falling back to
 * the licenses the posting asks for when the title alone is generic ("Teacher", "Classroom Teacher").
 */
final class Classifier {

	public const OTHER = 'Other / General';

	/** Substitute posting kinds; '' means a regular (contracted) teaching job. */
	public const SUB_KINDS = array(
		'daily'     => 'Daily / on-call sub',
		'building'  => 'Building sub',
		'long_term' => 'Long-term sub',
	);

	/**
	 * Subject => title/license patterns, checked in order; the first match wins, so the more
	 * specific areas come first ("Special Education Math" is Special Education, "Language Arts"
	 * isn't Art, "K4-8 Music" is Music). Grade-level buckets (Early Childhood, Elementary,
	 * Middle Grades) come last and catch general classroom posts.
	 */
	private const SUBJECTS = array(
		'Special Education'      => '\bspecial\s*ed|\bsped\b|\bsp\.?\s?ed\b|cross[\s-]*categorical|\bebd?\b|emotional|behavio(u)?ral disab|learning disab|\bsld\b|intellectual disab|cognitive disab|\bautism|\basd\b|\biep\b|deaf|hard of hearing|visual(ly)? impair|blind|orthopedic|significant disab|exceptional ed|resource teacher|inclusion|\bsdc\b',
		'ESL / Bilingual'        => '\besl\b|\bell\b|\besol\b|\btesol\b|english (language )?learner|bilingual|dual language|multilingual|\bmll\b|\bel teacher\b|english as a second',
		'Reading & Literacy'     => 'reading|literacy|\bdyslexia',
		'Math'                   => '\bmath|algebra|geometry|calculus|statistics',
		'CTE / Technology'       => 'technology ed|tech(nology)? ed|tech\. ed|business ed|\bbusiness\b|marketing|family (and|&) consumer|\bfacs\b|agri|engineering|\bcte\b|career and tech|career & tech|computer science|coding|computer|culinary|automotive|welding|manufacturing|woods|construction|robotics|\bmedia production|digital media|\bpltw\b|project lead the way',
		'Science'                => 'science|biology|chemistry|physics|earth sci|environmental|anatomy|\bstem\b|steam',
		'English / Language Arts' => '\benglish\b|\bela\b|language arts|literature|writing|journalism|speech and debate|composition',
		'Social Studies'         => 'social studies|history|civics|government|economics|psychology|sociology|geography|humanities',
		'World Languages'        => 'spanish|french|german|chinese|mandarin|latin\b|world language|foreign language|hmong|arabic|japanese|italian|\basl\b|american sign|russian|hebrew|ojibwe|menominee',
		'Music'                  => 'music|\bband\b|choir|choral|orchestra|strings',
		'Art'                    => '\bart\b|\barts\b|ceramics|visual art|drawing|painting|photography|theat(er|re)|drama|dance',
		'Physical Ed & Health'   => 'physical ed|phy\.?\s?ed|\bp\.?e\.?\b|\bhealth\b|adapted pe|wellness|fitness',
		'Library & Media'        => 'librar|media specialist|\blmc\b|instructional media',
		'Gifted & Talented'      => 'gifted|talented|advanced learn|\bgt\b',
		'Intervention / Title I' => 'interventionist|intervention|title i\b|title 1\b|\bmtss\b|\brti\b|academic support',
		'Early Childhood'        => '\b[34]\s*-?\s*k\b|\b4yo|pre-?\s*k\b|pre-?kindergarten|kindergarten|early childhood|pre-?school|head start|early learning|\bk4\b|\bk5\b|\bk3\b',
		'Elementary'             => 'elementary|primary|grade\s*[1-5]\b|\b[1-5](st|nd|rd|th)\s*grade|first grade|second grade|third grade|fourth grade|fifth grade|multi-?age|\bk\s*-\s*[1-5]\b|classroom teacher|homeroom|montessori|lower school',
		'Middle Grades'          => 'middle|grade\s*[6-8]\b|\b[6-8]th\s*grade|sixth grade|seventh grade|eighth grade|junior high',
	);

	/** License words (WECAN's license names) for when the title gives nothing away. */
	private const LICENSE_SUBJECTS = array(
		'Special Education'      => 'special education|cross categorical|emotional behavioral|learning disab|intellectual disab|deaf|visual|orthopedic|early childhood - special',
		'Early Childhood'        => 'early childhood|kindergarten',
		'ESL / Bilingual'        => 'english as a second|bilingual',
		'Reading & Literacy'     => 'reading',
		'Math'                   => 'mathematics',
		'CTE / Technology'       => 'technology education|business|marketing|family and consumer|agriculture|computer science|engineering',
		'Science'                => 'science|biology|chemistry|physics',
		'English / Language Arts' => 'english|language arts',
		'Social Studies'         => 'social studies|history|economics|psychology|geography|political',
		'World Languages'        => 'spanish|french|german|chinese|latin|japanese|world language|sign language',
		'Music'                  => 'music',
		'Art'                    => '\bart\b|theat',
		'Physical Ed & Health'   => 'physical education|health',
		'Library & Media'        => 'library|media',
		'Elementary'             => 'elementary|regular education|grades 1|kindergarten through grade',
	);

	private const BANDS = array(
		'Early Childhood' => '\b[34]\s*-?\s*k\b|pre-?\s*k|kindergarten|early childhood|pre-?school|early learning|head start',
		'Elementary'      => 'elementary|primary|grade\s*[1-5]\b|\b[1-5](st|nd|rd|th)\s*grade|lower school|intermediate',
		'Middle'          => 'middle|junior high|grade\s*[6-8]\b|\b[6-8]th\s*grade',
		'High School'     => 'high school|\bhigh\b|\bhs\b|secondary|senior high|grades?\s*9|\b9-12\b|upper school',
		'K-12'            => '\bk\s*-\s*12\b|\bk12\b|district-?wide|all grades|itinerant',
	);

	public static function subject( string $title, string $position_type, array $licenses = array() ): string {
		$found = self::first_match( self::SUBJECTS, $title );
		if ( $found ) {
			return $found;
		}
		if ( $licenses ) {
			$found = self::first_match( self::LICENSE_SUBJECTS, implode( ' | ', $licenses ) );
			if ( $found ) {
				return $found;
			}
		}
		return self::OTHER;
	}

	public static function grade_band( string $title, string $location ): string {
		return self::first_match( self::BANDS, $title )
			?: self::first_match( self::BANDS, $location )
			?: 'Unspecified';
	}

	/**
	 * Which kind of substitute job this is, or '' for a regular teaching job. Long-term subs are
	 * often posted as type "Teacher" with the term in the title, so the title counts too.
	 */
	public static function sub_kind( string $title, string $position_type ): string {
		$is_sub = stripos( $position_type, 'substitute' ) !== false || preg_match( '/\bsub(stitute)?s?\b|guest teacher/i', $title );
		if ( ! $is_sub ) {
			return '';
		}
		if ( preg_match( '/long[- ]?term|\bLTS\b|\bLT\b|maternity|parental|\bleave\b|semester|year[- ]long|\b(through|until|thru)\b/i', $title ) ) {
			return 'long_term';
		}
		if ( preg_match( '/building|permanent|dedicated|site[- ]based|full[- ]time sub/i', $title ) ) {
			return 'building';
		}
		return 'daily';
	}

	/** Roles a posting can have, in the order the site lists them. */
	public const ROLES = array(
		'teacher'    => 'Teacher',
		'substitute' => 'Substitute teacher',
		'aide'       => 'Aide / paraprofessional',
		'staff'      => 'School staff',
	);

	/** WECAN position types that are teaching jobs; every other type is school staff. */
	private const TEACHING_TYPES = array( 'Teacher', 'Teacher Leader', 'Substitute Teachers' );

	/**
	 * WECAN position type => the staff area shown on /jobs/ (Board::staff_type() gives the same
	 * names to other boards' titles). WECAN's "Assistant/Aide" bus, health and recess aides take
	 * the area their title names.
	 */
	public const STAFF_AREAS = array(
		'Administrator'                 => 'Administration',
		'Therapists and Pupil Services' => 'Therapists & pupil services',
		'Nurse'                         => 'Nursing & health',
		'Clerical'                      => 'Office & clerical',
		'Computer Support'              => 'Technology',
		'Custodial/Maintenance'         => 'Custodial & maintenance',
		'Food Service'                  => 'Food service',
		'Bus Drivers/Transportation'    => 'Transportation',
		'Coach'                         => 'Coaching',
		'Co-Curricula Advisory'         => 'Club & activity advisor',
		'Community Recreation'          => 'Recreation & child care',
		'Other'                         => 'Other school staff',
	);

	/**
	 * Aide (a classroom-aide title, or WECAN's "Assistant/Aide" type minus bus, health and recess
	 * aides), substitute teacher, teacher (WECAN's teaching types, or a teaching title elsewhere),
	 * or school staff for every other job.
	 */
	public static function role( string $title, string $position_type, string $sub_kind ): string {
		if ( Sources\Board::is_aide( $title ) ) {
			return 'aide';
		}
		// WECAN's "Other" type also holds early-childhood teachers ("Early Head Start Teacher"), so a
		// teaching title counts there, unless it's recreation ("Water Aerobics Instructor").
		$other_teaching = 'Other' === $position_type && Sources\Board::is_teaching( $title ) && ! in_array( Sources\Board::staff_type( $title ), array( 'Community Recreation', 'Coach' ), true );
		if ( ! $other_teaching && ! in_array( $position_type, self::TEACHING_TYPES, true ) ) {
			return 'staff';
		}
		return '' === $sub_kind ? 'teacher' : 'substitute';
	}

	/** The staff area of a school-staff posting (see STAFF_AREAS); '' for any other role. */
	public static function staff_area( string $role, string $title, string $position_type ): string {
		if ( 'staff' !== $role ) {
			return '';
		}
		$type = isset( self::STAFF_AREAS[ $position_type ] ) && 'Other' !== $position_type ? $position_type : Sources\Board::staff_type( $title );
		return self::STAFF_AREAS[ $type ];
	}

	/**
	 * Every column this plugin works out for a posting: role, county, subject, grade band,
	 * substitute kind and normalized pay. Pay comes from the board's own pay field, else the
	 * detail page.
	 *
	 * @param array $row     Posting with at least title, employer, location, position_type, pay_text.
	 * @param array $details Decoded detail-page data (may be empty).
	 */
	public static function derive( array $row, array $details, Places $places ): array {
		$county = $places->resolve( $row['employer'], $row['location'] );
		$pay    = Pay::parse( (string) ( ( $row['pay_text'] ?? '' ) ?: ( $details['salary'] ?? '' ) ) );
		$kind   = self::sub_kind( $row['title'], $row['position_type'] );
		if ( 'daily' === $kind && 'year' === $pay['unit'] ) {
			$kind = 'building'; // A salaried "district substitute" is a full-time, every-day sub.
		}
		$role = self::role( $row['title'], $row['position_type'], $kind );
		$said = implode( ' ', array( $row['title'], $row['url'] ?? '', $row['apply_url'] ?? '', $details['summary'] ?? '', $details['agency_text'] ?? '' ) );
		if ( 'aide' === $role || 'staff' === $role ) {
			// Employer routes in agencies.json are for substitute teachers; for aides and other staff only the posting's own words count.
			$named  = Agencies::mentioned( $said );
			$agency = 1 === count( $named )
				? array( 'agency' => $named[0], 'basis' => 'posting' )
				: ( '' === $kind ? array( 'agency' => Agencies::DIRECT, 'basis' => 'direct' ) : array( 'agency' => Agencies::UNKNOWN, 'basis' => 'unknown' ) );
		} else {
			$agency = Agencies::for_posting( $row['employer'], $kind, $said );
		}
		// Subjects are teaching subjects ("Physical Ed & Health" isn't a coach's or nurse's subject).
		$subject = 'staff' === $role ? self::OTHER : self::subject( $row['title'], $row['position_type'], $details['licenses'] ?? array() );
		$band    = self::grade_band( $row['title'], $row['location'] );
		$req     = Requirements::for_posting(
			array_merge(
				$row,
				array(
					'role'       => $role,
					'sub_kind'   => $kind,
					'subject'    => $subject,
					'grade_band' => $band,
				)
			),
			$details
		);
		return array(
			'role'          => $role,
			'county_code'   => $county['code'],
			'county_method' => $county['method'],
			'subject'       => $subject,
			'grade_band'    => $band,
			'sub_kind'      => $kind,
			'pay_min'       => $pay['min'],
			'pay_max'       => $pay['max'],
			'pay_unit'      => $pay['unit'],
			'pay_basis'     => $pay['basis'],
			'pay_day'       => $pay['day'],
			'agency'        => $agency['agency'],
			'agency_basis'  => $agency['basis'],
			'req_degree'    => $req['degree'],
			'req_licenses'  => substr( implode( ',', array_filter( array_column( $req['licenses'], 'key' ) ) ), 0, 255 ),
			'requirements'  => (string) wp_json_encode( $req, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		);
	}

	private static function first_match( array $patterns, string $text ): string {
		foreach ( $patterns as $label => $pattern ) {
			if ( preg_match( '/' . $pattern . '/i', $text ) ) {
				return $label;
			}
		}
		return '';
	}
}

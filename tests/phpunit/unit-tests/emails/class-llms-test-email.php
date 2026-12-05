<?php
/**
 * Tests for the LLMS_Email class.
 *
 * @package LifterLMS/Tests/Emails
 *
 * @group emails
 *
 * @since [version]
 */
class LLMS_Test_Email extends LLMS_UnitTestCase {

	/**
	 * Test that a recipient name containing address list delimiters can't split the recipient into several addresses.
	 *
	 * @since [version]
	 *
	 * @return void
	 */
	public function test_add_recipient_name_with_address_delimiters() {

		$user_id = $this->factory->user->create(
			array(
				'first_name' => 'Jane, "JJ"',
				'last_name'  => 'Doe;',
				'user_email' => 'jane@example.com',
			)
		);

		$email = new LLMS_Email();

		$this->assertTrue( $email->add_recipient( $user_id ) );
		$this->assertTrue( $email->add_recipient( $user_id, 'cc' ) );
		$this->assertTrue( $email->add_recipient( 'parent@example.com', 'bcc', 'Doe, <John>' ) );

		$this->assertEquals( array( 'Jane JJ Doe <jane@example.com>' ), $email->get_recipient() );
		$this->assertContains( 'Cc: Jane JJ Doe <jane@example.com>', $email->get_headers() );
		$this->assertContains( 'Bcc: Doe John <parent@example.com>', $email->get_headers() );
	}
}

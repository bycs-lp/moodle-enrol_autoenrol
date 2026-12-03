<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Autoenrol enrolment tests.
 *
 * @package    enrol_autoenrol
 * @category   test
 * @copyright  2026 LightMoon Projects
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_autoenrol;

use context_course;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/enrol/autoenrol/lib.php');
require_once($CFG->dirroot . '/enrol/autoenrol/tests/testable_enrol_autoenrol_plugin.php');

/**
 * Autoenrol enrolment tests.
 */
final class lib_test extends \advanced_testcase {
    /**
     * Ensure disabled welcome messages do not submit notifications.
     *
     * @covers ::enrol_autoenrol->email_welcome_message
     * [CoversFunction(::enrol_autoenrol->email_welcome_message)]
     */
    public function test_welcome_disabled_submits_no_message(): void {
        $this->resetAfterTest();

        $plugin = new testable_enrol_autoenrol_plugin();
        [$course, $instance, $teacher, $user] = $this->create_welcome_fixture(0);
        $sink = $this->redirectMessages();

        $result = $plugin->user_autoenrol($instance, $user);

        $this->assertTrue($result);
        $this->assertSame(0, $plugin->welcomecallcount);
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * Ensure welcome messages are sent once through the Message API.
     *
     * @covers ::enrol_autoenrol->email_welcome_message
     * [CoversFunction(::enrol_autoenrol->email_welcome_message)]
     */
    public function test_welcome_enabled_submits_one_message_with_expected_payload(): void {
        $this->resetAfterTest();

        $plugin = new testable_enrol_autoenrol_plugin();
        [$course, $instance, $teacher, $user] = $this->create_welcome_fixture(ENROL_SEND_EMAIL_FROM_COURSE_CONTACT);
        $context = context_course::instance($course->id);
        $courseurl = course_get_url($course)->out(false);
        $sink = $this->redirectMessages();

        $result = $plugin->user_autoenrol($instance, $user);

        $this->assertTrue($result);
        $this->assertSame(1, $plugin->welcomecallcount);

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);

        $message = reset($messages);
        $this->assertSame('enrol_autoenrol', $message->component);
        $this->assertSame('course_welcome', $message->eventtype);
        $this->assertSame((int) $teacher->id, (int) $message->useridfrom);
        $this->assertSame((int) $user->id, (int) $message->useridto);
        $this->assertSame('Welcome to Application & Eligibility Review', $message->subject);
        $this->assertSame($message->subject, $message->smallmessage);
        $this->assertSame((int) FORMAT_PLAIN, (int) $message->fullmessageformat);
        $this->assertSame(1, (int) $message->notification);
        $this->assertSame($courseurl, $message->contexturl);
        $this->assertSame(format_string($course->fullname, true, ['context' => $context]), $message->contexturlname);

        $this->assertStringContainsString(fullname($user), $message->fullmessagehtml);
        $this->assertStringContainsString(
            format_string($course->fullname, true, ['context' => $context]),
            $message->fullmessagehtml
        );
        $this->assertStringContainsString($courseurl, $message->fullmessagehtml);
        $this->assertStringContainsString('<div dir="rtl">خوش آمدید</div>', $message->fullmessagehtml);

        $this->assertStringContainsString(fullname($user), $message->fullmessage);
        $this->assertStringContainsString('Application & Eligibility Review', $message->fullmessage);
        $this->assertStringContainsString($courseurl, $message->fullmessage);
        $this->assertStringContainsString('خوش آمدید', $message->fullmessage);
        $this->assertDoesNotMatchRegularExpression('/<[^>]+>/', $message->fullmessage);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('subject_normalisation_provider')]
    /**
     * Ensure the welcome sender can be exercised directly for subject edge cases.
     *
     * @param string $coursename
     * @param string $expectedsubject
     *
     * @covers ::enrol_autoenrol->email_welcome_message
     * [CoversFunction(::enrol_autoenrol->email_welcome_message)]
     */
    public function test_subject_normalisation_cases(string $coursename, string $expectedsubject): void {
        global $DB;

        $this->resetAfterTest();

        $plugin = new testable_enrol_autoenrol_plugin();
        [$course, $instance, $teacher, $user] = $this->create_welcome_fixture(ENROL_SEND_EMAIL_FROM_COURSE_CONTACT);
        $course->fullname = $coursename;
        $DB->update_record('course', $course);
        $instance->courseid = $course->id;
        $sink = $this->redirectMessages();

        $plugin->send_welcome_message($instance, $user);

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertSame('enrol_autoenrol', $message->component);
        $this->assertSame('course_welcome', $message->eventtype);
        $this->assertSame($expectedsubject, $message->subject);
        $this->assertSame($expectedsubject, $message->smallmessage);
    }

    /**
     * Ensure the noreply sender remains supported.
     *
     * @covers ::enrol_autoenrol->email_welcome_message
     * [CoversFunction(::enrol_autoenrol->email_welcome_message)]
     */
    public function test_welcome_message_can_use_noreply_sender(): void {
        $this->resetAfterTest();

        $plugin = new testable_enrol_autoenrol_plugin();
        [$course, $instance, $teacher, $user] = $this->create_welcome_fixture(ENROL_SEND_EMAIL_FROM_NOREPLY);
        $sink = $this->redirectMessages();

        $plugin->send_welcome_message($instance, $user);

        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertSame(\core_user::get_noreply_user()->id, (int) $message->useridfrom);
        $this->assertSame((int) $user->id, (int) $message->useridto);
    }

    /**
     * Ensure the existing call sites still route through the shared welcome sender.
     *
     * @covers ::enrol_autoenrol->email_welcome_message
     * [CoversFunction(::enrol_autoenrol->email_welcome_message)]
     */
    public function test_welcome_call_sites_route_through_shared_method(): void {
        $contents = file_get_contents(__DIR__ . '/../lib.php');

        $this->assertSame(2, preg_match_all('/->email_welcome_message\(\$instance,\s*\$[A-Z_a-z]+\)/', $contents));
        $this->assertSame(1, preg_match_all('/function email_welcome_message\(/', $contents));
        $this->assertSame(1, preg_match_all('/\$message->courseid\s*=\s*\$course->id;/', $contents));
        $this->assertSame(1, preg_match_all('/message_send\(\$message\)/', $contents));
        $this->assertSame(0, preg_match_all(
            '/email_to_user\(\$user,\s*\$[A-Z_a-z]+,\s*\$subject,\s*\$messagetext,\s*\$messagehtml\)/',
            $contents
        ));
    }

    /**
     * Subject normalisation cases.
     *
     * @return array
     */
    public static function subject_normalisation_provider(): array {
        return [
            'literal ampersand' => [
                'Application & Eligibility Review',
                'Welcome to Application & Eligibility Review',
            ],
            'encoded ampersand' => [
                'Application &amp; Eligibility Review',
                'Welcome to Application & Eligibility Review',
            ],
            'apostrophe' => [
                'Doctors\' Orientation',
                'Welcome to Doctors\' Orientation',
            ],
            'quotes' => [
                '"Application Review"',
                'Welcome to "Application Review"',
            ],
            'persian' => [
                'آمادگی و ارزیابی',
                'Welcome to آمادگی و ارزیابی',
            ],
        ];
    }

    /**
     * Create a course, instance, teacher and learner for welcome-message tests.
     *
     * @param int $sendoption
     * @return array
     */
    private function create_welcome_fixture(int $sendoption): array {
        global $CFG, $DB;

        $enabled = array_filter(
            explode(',', (string) get_config('', 'enrol_plugins_enabled'))
        );

        if (!in_array('autoenrol', $enabled, true)) {
            $enabled[] = 'autoenrol';
            set_config('enrol_plugins_enabled', implode(',', $enabled));
        }

        unset($CFG->enrol_plugins_enabled_cache);

        $generator = $this->getDataGenerator();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $teacherrole = $DB->get_record('role', ['shortname' => 'teacher'], '*', MUST_EXIST);
        $CFG->coursecontact = (string) $teacherrole->id;

        $course = $generator->create_course([
            'fullname' => 'Application &amp; Eligibility Review',
            'shortname' => 'AER',
        ]);
        $teacher = $generator->create_user([
            'firstname' => 'Course',
            'lastname' => 'Teacher',
            'email' => 'teacher@example.com',
        ]);
        $user = $generator->create_user([
            'firstname' => 'Student',
            'lastname' => 'Example',
            'email' => 'student@example.com',
        ]);

        role_assign($teacherrole->id, $teacher->id, context_course::instance($course->id)->id);

        /** @var \enrol_autoenrol_plugin $plugin */
        $plugin = enrol_get_plugin('autoenrol');
        $welcomehtml = '<p>Hello {$a->fullname}</p><div dir="rtl">خوش آمدید</div><p><a href="{$a->link}">{$a->coursename}</a></p>';
        $instanceid = $plugin->add_instance($course, [
            'status' => ENROL_INSTANCE_ENABLED,
            'roleid' => $studentrole->id,
            'customint1' => 0,
            'customint4' => 1,
            'customint7' => $sendoption,
            'customint8' => 0,
            'customtext1' => $welcomehtml,
        ]);
        $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);

        return [$course, $instance, $teacher, $user];
    }

    /**
     * Build the submitted instance form data.
     *
     * @param int $method the "Enrol When" value
     * @return array
     */
    private function get_form_data(int $method): array {
        global $DB;
        return [
            'name' => '',
            'status' => ENROL_INSTANCE_ENABLED,
            'roleid' => $DB->get_field('role', 'id', ['shortname' => 'student']),
            'enrolperiod' => 0,
            'expirynotify' => 0,
            'expirythreshold' => 86400,
            'enrolstartdate' => 0,
            'enrolenddate' => 0,
            'customint1' => $method,
            'customint3' => 0,
            'customint4' => 0,
            'customint5' => 0,
            'customint6' => 0,
            'customint7' => 0,
            'customint8' => 0,
            'customchar1' => '',
            'customchar3' => '-',
            'availabilityconditionsjson' => '',
        ];
    }

    /**
     * Users without enrol/autoenrol:method must not switch an instance to login enrolment.
     *
     * @covers ::enrol_autoenrol->edit_instance_validation
     */
    public function test_edit_instance_validation_rejects_login_method_without_capability(): void {
        $this->resetAfterTest();
        set_config('loginenrol', 1, 'enrol_autoenrol');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = context_course::instance($course->id);
        $data = $this->get_form_data(1);
        $instance = (object) ['id' => null, 'courseid' => $course->id, 'roleid' => $data['roleid'], 'customint1' => 0];
        $this->setUser($teacher);

        $errors = enrol_get_plugin('autoenrol')->edit_instance_validation($data, [], $instance, $context);

        $this->assertArrayHasKey('customint1', $errors);
    }

    /**
     * Managers may set login enrolment and teachers may keep an existing value.
     *
     * @covers ::enrol_autoenrol->edit_instance_validation
     */
    public function test_edit_instance_validation_accepts_login_method_with_capability(): void {
        $this->resetAfterTest();
        set_config('loginenrol', 1, 'enrol_autoenrol');
        $course = $this->getDataGenerator()->create_course();
        $manager = $this->getDataGenerator()->create_and_enrol($course, 'manager');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = context_course::instance($course->id);
        $plugin = enrol_get_plugin('autoenrol');
        $data = $this->get_form_data(1);

        $this->setUser($manager);
        $instance = (object) ['id' => null, 'courseid' => $course->id, 'roleid' => $data['roleid'], 'customint1' => 0];
        $this->assertSame([], $plugin->edit_instance_validation($data, [], $instance, $context));

        $this->setUser($teacher);
        $instance = (object) ['id' => 1, 'courseid' => $course->id, 'roleid' => $data['roleid'], 'customint1' => 1];
        $this->assertSame([], $plugin->edit_instance_validation($data, [], $instance, $context));
    }

    /**
     * A course restore run by a teacher without enrol/autoenrol:method must not create a login instance.
     *
     * @covers ::enrol_autoenrol->restore_instance
     */
    public function test_restore_instance_clamps_login_method_without_capability(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $this->resetAfterTest();
        set_config('loginenrol', 1, 'enrol_autoenrol');
        set_config('enrol_plugins_enabled', 'manual,autoenrol');

        $generator = $this->getDataGenerator();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);

        // Source course with a login time autoenrol instance.
        $source = $generator->create_course();
        $plugin = enrol_get_plugin('autoenrol');
        $plugin->add_instance($source, [
            'status' => ENROL_INSTANCE_ENABLED,
            'roleid' => $studentrole->id,
            'customint1' => 1,
        ]);

        // Target course with a teacher who lacks enrol/autoenrol:method.
        $target = $generator->create_course();
        $teacher = $generator->create_and_enrol($target, 'editingteacher');
        $targetcontext = context_course::instance($target->id);
        $this->assertTrue(has_capability('moodle/restore:restorecourse', $targetcontext, $teacher->id));
        $this->assertFalse(has_capability('enrol/autoenrol:method', $targetcontext, $teacher->id));

        // Back up the source course as an administrator.
        $this->setAdminUser();
        $backupid = 'zztestrestoreautoenrol';
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $source->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            get_admin()->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $backupfile = $bc->get_results()['backup_destination'];
        $bc->destroy();

        $tempdir = make_backup_temp_directory($backupid);
        $packer = get_file_packer('application/vnd.moodle.backup');
        $backupfile->extract_to_pathname($packer, $tempdir);

        // Restore into the target course as the teacher, including enrolment methods.
        $rc = new \restore_controller(
            $backupid,
            $target->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $teacher->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $rc->get_plan()->get_setting('users')->set_value(false);
        $rc->get_plan()->get_setting('enrolments')->set_value(\backup::ENROL_ALWAYS);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $instances = $DB->get_records('enrol', ['courseid' => $target->id, 'enrol' => 'autoenrol']);
        $this->assertCount(1, $instances);
        $restored = reset($instances);
        $this->assertEquals(0, $restored->customint1);
    }
}

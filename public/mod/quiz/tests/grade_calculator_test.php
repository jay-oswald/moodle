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

namespace mod_quiz;

/**
 * Unit tests for the grade calculator.
 *
 * @package    mod_quiz
 * @category   test
 * @copyright  2026 Safat Shahin <safat.shahin@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_quiz\grade_calculator
 */
final class grade_calculator_test extends \advanced_testcase {
    /**
     * Create a quiz with two finished attempts for a user.
     *
     * @param string $grademethod
     * @return array quiz and user records
     */
    private function create_quiz_with_attempts(string $grademethod): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quiz = $quizgenerator->create_instance([
            'course' => $course->id,
            'grade' => 100,
            'sumgrades' => 100,
            'grademethod' => $grademethod,
        ]);
        $DB->set_field('quiz', 'sumgrades', 100, ['id' => $quiz->id]);
        $user = $this->getDataGenerator()->create_user();

        foreach ([40, 70] as $i => $sumgrades) {
            $DB->insert_record('quiz_attempts', (object)[
                'quiz' => $quiz->id,
                'userid' => $user->id,
                'attempt' => $i + 1,
                'state' => quiz_attempt::FINISHED,
                'sumgrades' => $sumgrades,
                'uniqueid' => 5000 + $i,
                'layout' => '',
                'preview' => 0,
            ]);
        }

        return [$quiz, $user];
    }

    /**
     * Test both grade calculation paths with integer and string grading methods.
     *
     * @param string $grademethod
     * @param float $expectedgrade
     * @param bool $asinteger
     * @dataProvider grademethod_provider
     */
    public function test_recompute_final_grade_with_grademethod(
        string $grademethod,
        float $expectedgrade,
        bool $asinteger,
    ): void {
        global $DB;

        $this->resetAfterTest();
        [$quiz, $user] = $this->create_quiz_with_attempts($grademethod);
        $quizobj = quiz_settings::create($quiz->id);
        $quizobj->get_quiz()->grademethod = $asinteger ? (int)$grademethod : $grademethod;

        $quizobj->get_grade_calculator()->recompute_final_grade($user->id);
        $this->assertEquals($expectedgrade, $DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id, 'userid' => $user->id]));

        $DB->delete_records('quiz_grades', ['quiz' => $quiz->id]);
        $quizobj->get_grade_calculator()->recompute_all_final_grades();
        $this->assertEquals($expectedgrade, $DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id, 'userid' => $user->id]));
    }

    /**
     * @return array
     */
    public static function grademethod_provider(): array {
        $cases = [];
        foreach ([
            'highest' => [QUIZ_GRADEHIGHEST, 70],
            'average' => [QUIZ_GRADEAVERAGE, 55],
            'first' => [QUIZ_ATTEMPTFIRST, 40],
            'last' => [QUIZ_ATTEMPTLAST, 70],
        ] as $name => [$method, $grade]) {
            $cases["$name string"] = [$method, $grade, false];
            $cases["$name integer"] = [$method, $grade, true];
        }
        return $cases;
    }

    /**
     * Bulk average grade calculation must not include preview attempts.
     */
    public function test_recompute_all_average_ignores_previews(): void {
        global $DB;

        $this->resetAfterTest();
        [$quiz, $user] = $this->create_quiz_with_attempts(QUIZ_GRADEAVERAGE);
        $DB->insert_record('quiz_attempts', (object)[
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'attempt' => 3,
            'state' => quiz_attempt::FINISHED,
            'sumgrades' => 100,
            'uniqueid' => 5002,
            'layout' => '',
            'preview' => 1,
        ]);

        quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_all_final_grades();
        $this->assertEquals(55, $DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id, 'userid' => $user->id]));
    }

    /**
     * Recalculating a final grade picks up changed marks even when the attempt state is unchanged.
     */
    public function test_recompute_final_grade_updates_best_attempt_after_grade_change(): void {
        global $DB;

        $this->resetAfterTest();
        [$quiz, $user] = $this->create_quiz_with_attempts(QUIZ_GRADEHIGHEST);
        $calculator = quiz_settings::create($quiz->id)->get_grade_calculator();
        $calculator->recompute_final_grade($user->id);
        $this->assertEquals(70, $DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id, 'userid' => $user->id]));
        $this->assertEquals(1, $DB->get_field('quiz_attempts', 'attemptfirst', [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'attempt' => 1,
        ]));
        $this->assertEquals(1, $DB->get_field('quiz_attempts', 'attemptlast', [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'attempt' => 2,
        ]));
        $this->assertEquals(1, $DB->get_field('quiz_attempts', 'gradehighest', [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'attempt' => 2,
        ]));

        $DB->set_field('quiz_attempts', 'sumgrades', 90, ['quiz' => $quiz->id, 'userid' => $user->id, 'attempt' => 1]);
        $calculator->recompute_final_grade($user->id);

        $this->assertEquals(90, $DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id, 'userid' => $user->id]));
        $this->assertEquals(1, $DB->get_field('quiz_attempts', 'gradehighest', [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'attempt' => 1,
        ]));
        $this->assertEquals(0, $DB->get_field('quiz_attempts', 'gradehighest', [
            'quiz' => $quiz->id,
            'userid' => $user->id,
            'attempt' => 2,
        ]));
    }
}

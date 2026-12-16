<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/lib/QuestionBank.php';

/**
 * Unit coverage for the shared add/edit question validator: malformed
 * correct-option values must be rejected before any write deletes answers.
 */
final class QuestionBankValidationTest extends TestCase
{
    /** @return array<string, string> */
    private static function basePost(): array
    {
        return [
            'desc' => 'validation question',
            'code_desc' => '',
            'prog-lang' => '',
            'answer1' => 'One',
            'answer2' => 'Two',
            'answer3' => 'Three',
            'answer4' => 'Four',
            'type' => 'mc',
            'quizID' => '1',
            'iscorrect' => 'answer1',
        ];
    }

    public function testTrueFalseRejectsCorrectOptionOutsideItsRange(): void
    {
        $post = self::basePost();
        $post['type'] = 'tf';
        $post['iscorrect'] = 'answer3';

        $form = QuestionBank::validateForm($post, false);

        $this->assertSame('iscorrect', $form['error']);
    }

    public function testMultipleChoiceRejectsUnknownCorrectOption(): void
    {
        $post = self::basePost();
        $post['iscorrect'] = 'answer5';

        $form = QuestionBank::validateForm($post, false);

        $this->assertSame('iscorrect', $form['error']);
    }

    public function testUnknownQuestionTypeRejected(): void
    {
        $post = self::basePost();
        $post['type'] = 'essay';

        $form = QuestionBank::validateForm($post, false);

        $this->assertSame('type', $form['error']);
    }

    public function testValidFormsPassValidation(): void
    {
        $this->assertNull(QuestionBank::validateForm(self::basePost(), false)['error']);

        $tf = self::basePost();
        $tf['type'] = 'tf';
        $tf['iscorrect'] = 'answer2';
        $this->assertNull(QuestionBank::validateForm($tf, false)['error']);
    }

    public function testAnswerRowsRefusesInvalidCorrectOption(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QuestionBank::answerRows('tf', 'answer3', 'True', 'False', '', '');
    }
}

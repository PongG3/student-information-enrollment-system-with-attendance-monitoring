<?php

namespace Database\Seeders;

/**
 * The BS Information Technology curriculum (offered 2018-2019), from the school's curriculum sheet.
 *
 * Subjects BSIT shares with BSCS keep their own details; BSIT's units, hours, year standing and prerequisites are
 * stored on its curriculum entries (e.g. ITEC 80 is 2 lec + 1 lab with 3rd year standing here, DCIT 25 needs
 * DCIT 50). Run with: php artisan db:seed --class=BsitCurriculumSeeder
 */
class BsitCurriculumSeeder extends CurriculumSheetSeeder
{
    /** Professional electives (summary D, 12 units). */
    private const ELECTIVE = ['group' => 'elective'];

    private const SUBJECTS = [
        // First year, first semester
        [1, 1, 'GNED 02', 'Ethics', 3, 0, 3, 0, []],
        [1, 1, 'GNED 05', 'Purposive Communication', 3, 0, 3, 0, []],
        [1, 1, 'GNED 11', 'Kontekstwalisadong Komunikasyon sa Filipino', 3, 0, 3, 0, []],
        [1, 1, 'COSC 50', 'Discrete Structure', 3, 0, 3, 0, []],
        [1, 1, 'DCIT 21', 'Introduction to Computing', 2, 1, 2, 3, []],
        [1, 1, 'DCIT 22', 'Computer Programming 1', 1, 2, 1, 6, []],
        [1, 1, 'FITT 1', 'Movement Enhancement', 2, 0, 2, 0, []],
        [1, 1, 'NSTP 1', 'National Service Training Program 1', 3, 0, 3, 0, []],
        [1, 1, 'CVSU 101', 'Institutional Orientation', 1, 0, 0, 0, [], ['non_credit' => true]],
        // First year, second semester
        [1, 2, 'GNED 01', 'Arts Appreciation', 3, 0, 3, 0, []],
        [1, 2, 'GNED 06', 'Science, Technology, and Society', 3, 0, 3, 0, []],
        [1, 2, 'GNED 12', 'Dalumat Ng/Sa Filipino', 3, 0, 3, 0, ['GNED 11']],
        [1, 2, 'GNED 03', 'Mathematics in the Modern World', 3, 0, 3, 0, []],
        [1, 2, 'DCIT 23', 'Computer Programming 2', 1, 2, 1, 6, ['DCIT 22']],
        [1, 2, 'ITEC 50', 'Web System and Technologies 1', 2, 1, 2, 3, ['DCIT 21']],
        [1, 2, 'FITT 2', 'Fitness Exercise', 2, 0, 2, 0, ['FITT 1']],
        [1, 2, 'NSTP 2', 'National Service Training Program 2', 3, 0, 3, 0, ['NSTP 1']],
        // Second year, first semester
        [2, 1, 'GNED 04', 'Mga Babasahin Hinggil sa Kasaysayan ng Pilipinas', 3, 0, 3, 0, []],
        [2, 1, 'GNED 07', 'The Contemporary World', 3, 0, 3, 0, []],
        [2, 1, 'GNED 10', 'Gender and Society', 3, 0, 3, 0, []],
        [2, 1, 'GNED 14', 'Panitikang Panlipunan', 3, 0, 3, 0, ['GNED 12']],
        [2, 1, 'ITEC 55', 'Platform Technologies', 2, 1, 2, 3, ['DCIT 23']],
        [2, 1, 'DCIT 24', 'Information Management', 2, 1, 2, 3, ['DCIT 23']],
        [2, 1, 'DCIT 50', 'Object Oriented Programming', 2, 1, 2, 3, ['DCIT 23']],
        [2, 1, 'FITT 3', 'Physical Activities towards Health and Fitness I', 2, 0, 2, 0, ['FITT 1']],
        // Second year, second semester
        [2, 2, 'GNED 08', 'Understanding the Self', 3, 0, 3, 0, []],
        [2, 2, 'DCIT 25', 'Data Structures and Algorithms', 2, 1, 2, 3, ['DCIT 50']],
        [2, 2, 'ITEC 60', 'Integrated Programming and Technologies 1', 2, 1, 2, 3, ['DCIT 50', 'ITEC 55']],
        [2, 2, 'ITEC 65', 'Open Source Technology', 2, 1, 2, 3, [], ['standing' => 2] + self::ELECTIVE],
        [2, 2, 'DCIT 55', 'Advanced Database System', 2, 1, 2, 3, ['DCIT 24']],
        [2, 2, 'ITEC 70', 'Multimedia Systems', 2, 1, 2, 3, [], ['standing' => 2] + self::ELECTIVE],
        [2, 2, 'FITT 4', 'Physical Activities towards Health and Fitness II', 2, 0, 2, 0, ['FITT 1']],
        // Second year, mid-year
        [2, 3, 'STAT 2', 'Applied Statistics', 3, 0, 3, 0, [], ['standing' => 2]],
        [2, 3, 'ITEC 75', 'System Integration and Architecture 1', 2, 1, 2, 3, ['ITEC 60']],
        // Third year, first semester
        [3, 1, 'ITEC 80', 'Introduction to Human Computer Interaction', 2, 1, 2, 3, [], ['standing' => 3]],
        [3, 1, 'ITEC 85', 'Information Assurance and Security 1', 2, 1, 2, 3, ['ITEC 75']],
        [3, 1, 'ITEC 90', 'Network Fundamentals', 2, 1, 2, 3, ['ITEC 55']],
        [3, 1, 'INSY 55', 'System Analysis and Design', 2, 1, 2, 3, [], ['standing' => 3]],
        [3, 1, 'DCIT 26', 'Application Development and Emerging Technologies', 2, 1, 2, 3, ['DCIT 55']],
        [3, 1, 'DCIT 60', 'Methods of Research', 3, 0, 3, 0, [], ['standing' => 3]],
        // Third year, second semester
        [3, 2, 'GNED 09', 'Rizal: Life, Works, and Writings', 3, 0, 3, 0, ['GNED 04']],
        [3, 2, 'ITEC 95', 'Quantitative Methods (Modeling & Simulation)', 3, 0, 3, 0, ['COSC 50', 'STAT 2']],
        [3, 2, 'ITEC 101', 'Human Computer Interaction 2', 2, 1, 2, 3, ['ITEC 80'], self::ELECTIVE],
        [3, 2, 'ITEC 106', 'Web System and Technologies 2', 2, 1, 2, 3, ['ITEC 50'], self::ELECTIVE],
        [3, 2, 'ITEC 100', 'Information Assurance and Security 2', 2, 1, 2, 3, ['ITEC 85']],
        [3, 2, 'ITEC 105', 'Network Management', 2, 1, 2, 3, ['ITEC 90']],
        [3, 2, 'ITEC 200A', 'Capstone Project and Research 1', 3, 0, 0, 0, [], ['standing' => 3]],
        // Fourth year, first semester
        [4, 1, 'DCIT 65', 'Social and Professional Issues', 3, 0, 3, 0, [], ['standing' => 4]],
        [4, 1, 'ITEC 111', 'Integrated Programming and Technologies 2', 2, 1, 2, 3, ['ITEC 60']],
        [4, 1, 'ITEC 116', 'Systems Integration and Architecture 2', 2, 1, 2, 3, ['ITEC 75']],
        [4, 1, 'ITEC 110', 'Systems Administration and Maintenance', 2, 1, 2, 3, ['ITEC 100']],
        [4, 1, 'ITEC 200B', 'Capstone Project and Research 2', 3, 0, 0, 0, ['ITEC 200A']],
        // Fourth year, second semester
        [4, 2, 'ITEC 199', 'Practicum (minimum 486 hours)', 6, 0, 0, 0, [], ['standing' => 4]],
    ];

    protected function program(): array
    {
        return ['BSIT', 'BS Information Technology'];
    }

    protected function subjects(): array
    {
        return self::SUBJECTS;
    }
}

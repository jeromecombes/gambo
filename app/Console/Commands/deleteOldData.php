<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Document;
use App\Models\Grade;
use App\Models\Host;
use App\Models\HostAvailable;
use App\Models\Partner;
use App\Models\PasswordReset;
use App\Models\Student;
use App\Models\User;
use App\Models\UserAgent;
use App\Models\UserCode;

class deleteOldData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'delete:data {year-or-semester} {--v=false}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete data older than the specified year or semester';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $period = $this->argument('year-or-semester');
        $verbos = $this->option('v') != 'false';

        if (preg_match('/(Spring |Fall )?(\d{4})/i', $period, $matches)) {
            $semester = strtolower($matches[1]) == 'fall ' ? 'Fall' : 'Spring';
            $semesterInt = $semester == 'Spring' ? 1 : 2;
            $year = $matches[2];
            $period = $semester . ' ' . $matches[2];
        } else {
            $this->warn("Invalid year or semester.");
            return 0;
        }

        if (!$this->confirm("Are you sure to want deleting all data older than $period ?")) {
            return 0;
        }

        if ($this->confirm("Do you want to backup the database and the documents ?")) {
            $this->call('backup:run');
        }

        echo "Deleting all data older than $period ...\n";

        if ($verbos) {
            DB::enableQueryLog();
        }

        // Tables that contain the semester field
        $models = [
            \App\Models\RHCourse::class,
            \App\Models\RHCourseAssignment::class,
            \App\Models\CourseChoice::class,
            \App\Models\RHCoursePublish::class,
            \App\Models\RHCourseLock::class,
            \App\Models\UnivCourse::class,
            \App\Models\Dates::class,
            \App\Models\Evaluation::class,
            \App\Models\EvaluationEnabled::class,
            \App\Models\Grade::class,
            \App\Models\Housing::class,
            \App\Models\HousingTerm::class,
            \App\Models\HousingAssignment::class,
            \App\Models\HousingClosed::class,
            \App\Models\Internship::class,
            \App\Models\Student::class,
            \App\Models\Tutoring::class,
            \App\Models\UnivReg::class,
            \App\Models\UnivReg2::class,
            \App\Models\UnivReg3::class,
            \App\Models\UnivRegLock::class,
            \App\Models\UnivRegShow::class,
            \App\Models\UnivReg::class,
        ];

        foreach ($models as $model) {
            if ($verbos) {
                echo $model . "\n";
            }

            for ($current = 2011; $current <= $year; $current++) {
                $semesters = ['Spring ', 'Fall '];

                if ($current == $year and $semester == 'Spring') {
                    continue;
                }
                elseif ($current == $year) {
                    $semesters = ['Spring '];
                }

                foreach ($semesters as $elem) {
                    $currentSemester = $elem . $current;

                    $model::where('semester', $currentSemester)
                        ->orWhereNull('semester')
                        ->delete();
                }
            }
        }

        // Documents
        $students = Student::all();
        $max = $students->max('id');

        $deleted_students = [];

        for ($i = 1; $i < $max; $i++) {
            if (!$students->find($i)) {
                $deleted_students[] = $i;
            }
        }

        Document::whereIn('student', $deleted_students)
            ->orWhereNull('student')
            ->delete();

        $documents = Document::all();
        $max = $documents->max('id');

        $deleted_documents = [];

        for ($i = 1; $i < $max; $i++) {
            if (!$documents->find($i)) {
                $deleted_documents[] = $i;
            }
        }

        if (!empty($deleted_documents)) {

            foreach (scandir(storage_path('app/')) as $folder1) {
                if (!is_numeric($folder1)) {
                    continue;
                }

                foreach (scandir(storage_path('app/') . $folder1) as $folder2) {
                    if (!is_numeric($folder2)) {
                        continue;
                    }

                    foreach ($deleted_documents as $doc) {
                        if (file_exists (storage_path('app/') . $folder1 . '/' . $folder2 . '/' . $doc)) {
                            echo 'Deleting storage/app/' . $folder1 . '/' . $folder2 . '/' . $doc . "\n";
                            unlink(storage_path('app/') . $folder1 . '/' . $folder2 . '/' . $doc);
                        }
                    }

                    if (count(scandir(storage_path('app/') . $folder1 . '/' . $folder2)) == 2) {
                        echo "Deleting folder $folder1/$folder2\n";
                        rmdir(storage_path('app/') . $folder1 . '/' . $folder2);
                    }
                }
                if (count(scandir(storage_path('app/') . $folder1)) == 2) {
                    echo "Deleting folder $folder1\n";
                    rmdir(storage_path('app/') . $folder1);
                }
            }
        }

        // Hosts
        HostAvailable::where('end', '<>', 0)
            ->where('end', '<', $year . $semesterInt)
            ->delete();

        $hosts = HostAvailable::all();
        $max = Host::max('id');

        $deleted_hosts = [];

        for ($i = 1; $i < $max; $i++) {
            if (!$hosts->where('logement_id', $i)->first()) {
                $deleted_hosts[] = $i;
            }
        }

        Host::whereIn('id', $deleted_hosts)->delete();

        // Partners
        Partner::where('end', '<>', 0)
            ->where('end', '<', $year . $semesterInt)
            ->delete();

        // Users
        $students = Student::pluck('user_id');
        $users = User::where('admin', 0)
            ->whereNotIn('id', $students)
            ->delete();

        $emails = User::pluck('email');
        PasswordReset::whereNotIn('email', $emails)->delete();

        // User agents and user codes
        $userIds = User::pluck('id');
        UserAgent::whereNotIn('user_id', $userIds)->delete();
        UserCode::whereNotIn('user_id', $userIds)->delete();

        if ($verbos) {
            dd(DB::getQueryLog());
        }

        return 0;
    }
}

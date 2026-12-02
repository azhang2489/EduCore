<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CourseRequest;
use App\Models\Course;
use App\Models\Program;
use App\Models\Section;
use App\Models\Student;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function index()
    {
        return view('admin.index');
    }

    public function programs(Request $request)
    {
        $programs = Program::with('faculty')->paginate(15);

        return view('admin.programs', compact('programs'));
    }

    public function courses(Request $request)
    {
        $courses = Course::with(['prerequisites', 'programs'])->paginate(15);

        return view('admin.courses', compact('courses'));
    }

    public function createCourse()
    {
        return view('admin.courses-create');
    }

    public function storeCourse(CourseRequest $request)
    {
        Course::create($request->validated());

        return redirect()->route('admin.courses')->with('success', 'Asignatura creada correctamente.');
    }

    public function editCourse(Course $course)
    {
        return view('admin.courses-edit', compact('course'));
    }

    public function updateCourse(CourseRequest $request, Course $course)
    {
        $course->update($request->validated());

        return redirect()->route('admin.courses')->with('success', 'Asignatura actualizada correctamente.');
    }

    public function destroyCourse(Course $course)
    {
        $course->delete();

        return redirect()->route('admin.courses')->with('success', 'Asignatura eliminada correctamente.');
    }

    public function sections(Request $request)
    {
        $sections = Section::with(['course', 'term', 'teacher'])->paginate(15);

        return view('admin.sections', compact('sections'));
    }

    public function students(Request $request)
    {
        $students = Student::with(['user', 'program'])->paginate(15);

        return view('admin.students', compact('students'));
    }
}

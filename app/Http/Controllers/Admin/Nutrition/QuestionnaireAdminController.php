<?php

namespace App\Http\Controllers\Admin\Nutrition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Nutrition\StoreQuestionnaireQuestionRequest;
use App\Http\Requests\Admin\Nutrition\UpdateQuestionnaireQuestionRequest;
use App\Models\Nutrition\QuestionnaireQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuestionnaireAdminController extends Controller
{
    use \App\Http\Controllers\Admin\ResourceIndexFallbacks;
    public function index(Request $request)
    {
        $tier = trim($request->string('tier')->toString());
        $section = trim($request->string('section')->toString());
        $search = trim($request->string('search')->toString());

        $tierCounts = QuestionnaireQuestion::query()
            ->select('model', DB::raw('COUNT(*) as total'))
            ->groupBy('model')
            ->pluck('total', 'model')
            ->all();

        $sections = QuestionnaireQuestion::query()
            ->whereNotNull('section')
            ->where('section', '<>', '')
            ->distinct()
            ->orderBy('section')
            ->pluck('section');

        $questions = QuestionnaireQuestion::query()
            ->select(['id', 'model', 'section', 'question', 'answer_type', 'options_scale', 'only_ask_if', 'clinical_reason', 'is_optional', 'sort_order'])
            ->when($tier !== '' && $tier !== 'all', fn ($q) => $q->where('model', $tier))
            ->when($section !== '', fn ($q) => $q->where('section', $section))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('question', 'like', $like)
                        ->orWhere('clinical_reason', 'like', $like)
                        ->orWhere('section', 'like', $like)
                        ->orWhere('options_scale', 'like', $like);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.nutrition.questions.index', [
            'questions' => $questions,
            'groupedQuestions' => $questions->getCollection()->groupBy('model'),
            'tierCounts' => $tierCounts,
            'totalQuestions' => array_sum($tierCounts),
            'sections' => $sections,
            'selectedTier' => $tier !== '' ? $tier : 'all',
            'selectedSection' => $section,
            'search' => $search,
        ]);
    }

    public function create()
    {
        return view('admin.nutrition.questions.create');
    }

    public function store(StoreQuestionnaireQuestionRequest $request)
    {
        QuestionnaireQuestion::create($request->validated());
        return redirect()->route('admin.nutrition.questions.index')->with('success', 'Question created successfully.');
    }

    public function edit(QuestionnaireQuestion $question)
    {
        return view('admin.nutrition.questions.edit', compact('question'));
    }

    public function update(UpdateQuestionnaireQuestionRequest $request, QuestionnaireQuestion $question)
    {
        $question->update($request->validated());
        return redirect()->route('admin.nutrition.questions.index')->with('success', 'Question updated successfully.');
    }

}

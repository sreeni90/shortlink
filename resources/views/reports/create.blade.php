<x-layouts.guest title="Report a link">
    <form method="POST" action="{{ route('reports.store') }}" class="card">
        @csrf
        <input type="hidden" name="submission_key" value="{{ old('submission_key', $submissionKey) }}">
        <p class="mb-4 text-sm">You do not need to open the link to report it. Reports go to the people who run this site, not to the link's owner.</p>
        <x-field name="alias" label="Alias (the part after {{ url('/r') }}/)" :value="$alias" required maxlength="40" autocapitalize="none" spellcheck="false" />
        <div class="mb-4">
            <label for="category" class="block text-sm font-medium">What is wrong with it?</label>
            <select id="category" name="category" class="field-input" required>
                @foreach ($categories as $value => $label)
                    <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-4">
            <label for="description" class="block text-sm font-medium">Details</label>
            <textarea id="description" name="description" rows="5" required minlength="10" maxlength="2000" class="field-input" @error('description') aria-invalid="true" aria-describedby="description-error" @enderror>{{ old('description') }}</textarea>
            @error('description')
                <p id="description-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </div>
        <button class="btn-primary">Send report</button>
    </form>
</x-layouts.guest>

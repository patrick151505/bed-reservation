<x-layouts.app title="Add User" breadcrumb="Users">
    <x-page-header title="Add User" subtitle="Give a staff member their own login." />

    <form method="POST" action="{{ route('users.store') }}" class="card max-w-4xl">
        @include('users._form')

        <div class="mt-8 flex gap-3">
            <button type="submit" class="btn-primary">Create User</button>
            <a href="{{ route('users.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-layouts.app>

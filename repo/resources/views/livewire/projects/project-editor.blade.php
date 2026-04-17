<div class="max-w-3xl space-y-4">
  <h1 class="text-2xl font-semibold">{{ $id ? 'Edit project' : 'New project' }}</h1>
  <form wire:submit="save" class="space-y-4 bg-white border border-slate-200 rounded p-6">
    <div><label class="block text-sm font-medium">Title</label>
      <input wire:model="title" class="mt-1 w-full border border-slate-300 rounded px-3 py-2">
      @error('title')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
    </div>
    <div><label class="block text-sm font-medium">Category</label>
      <input wire:model="category" class="mt-1 w-full border border-slate-300 rounded px-3 py-2">
      @error('category')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
    </div>
    <div><label class="block text-sm font-medium">Description</label>
      <textarea wire:model="description" rows="8" class="mt-1 w-full border border-slate-300 rounded px-3 py-2"></textarea>
      @error('description')<div class="text-rose-600 text-sm">{{ $message }}</div>@enderror
    </div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="block text-sm font-medium">Status</label>
        <select wire:model="status" class="mt-1 w-full border border-slate-300 rounded px-3 py-2">
          <option value="open">Open</option><option value="closed">Closed</option><option value="archived">Archived</option>
        </select>
      </div>
      <div><label class="block text-sm font-medium">Capacity <span class="text-slate-400 text-xs">(0 = unlimited)</span></label>
        <input type="number" min="0" wire:model="capacity" class="mt-1 w-full border border-slate-300 rounded px-3 py-2">
      </div>
    </div>
    <div class="flex justify-end">
      <button class="bg-emerald-600 hover:bg-emerald-700 text-white rounded px-4 py-2">Save project</button>
    </div>
  </form>
</div>

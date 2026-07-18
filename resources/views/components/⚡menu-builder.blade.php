<?php

use App\Actions\EnrichMenuItem;
use App\Enums\AiFeature;
use App\Enums\ContentSource;
use App\Enums\Station;
use App\Events\MenuAvailabilityChanged;
use App\Exceptions\AiCreditsExhaustedException;
use App\Exceptions\GeminiException;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    // Category modal
    public bool $showCategoryModal = false;

    public ?int $editingCategoryId = null;

    public string $catNameEn = '';

    public string $catNameHi = '';

    public string $catStation = 'kitchen';

    public bool $catActive = true;

    // Item modal
    public bool $showItemModal = false;

    public ?int $editingItemId = null;

    public ?int $itemCategoryId = null;

    public string $itemNameEn = '';

    public string $itemNameHi = '';

    public string $itemDescEn = '';

    public string $itemDescHi = '';

    public string $itemPrice = '0';

    public bool $itemVeg = false;

    public bool $itemAvailable = true;

    /** Display-only: the AI-estimated calories of the item being edited. */
    public ?int $editingCalories = null;

    public string $localeTab = 'en';

    /** @var array<int, array{name: string, price_delta: string}> */
    public array $variants = [];

    /** @var array<int, array{name: string, price: string, max_qty: string}> */
    public array $addons = [];

    /**
     * The owner's menu. The tenant global scope keeps this to their restaurant.
     */
    #[Computed]
    public function categories()
    {
        return MenuCategory::with([
            'items' => fn ($query) => $query->orderBy('sort_order'),
            'items.variants' => fn ($query) => $query->orderBy('sort_order'),
            'items.addons' => fn ($query) => $query->orderBy('sort_order'),
        ])->orderBy('sort_order')->get();
    }

    public function newCategory(): void
    {
        $this->authorize('create', MenuCategory::class);
        $this->reset(['editingCategoryId', 'catNameEn', 'catNameHi', 'catActive']);
        $this->catStation = 'kitchen';
        $this->showCategoryModal = true;
    }

    public function editCategory(int $id): void
    {
        $category = MenuCategory::findOrFail($id);
        $this->authorize('update', $category);

        $this->editingCategoryId = $category->id;
        $this->catNameEn = $category->name['en'] ?? '';
        $this->catNameHi = $category->name['hi'] ?? '';
        $this->catStation = $category->station->value;
        $this->catActive = $category->is_active;
        $this->showCategoryModal = true;
    }

    public function saveCategory(): void
    {
        $this->validate([
            'catNameEn' => ['required', 'string', 'max:255'],
            'catNameHi' => ['nullable', 'string', 'max:255'],
            'catStation' => ['required', Rule::enum(Station::class)],
        ]);

        $attributes = [
            'name' => array_filter(['en' => $this->catNameEn, 'hi' => $this->catNameHi], fn ($v) => $v !== ''),
            'station' => $this->catStation,
            'is_active' => $this->catActive,
        ];

        if ($this->editingCategoryId) {
            $category = MenuCategory::findOrFail($this->editingCategoryId);
            $this->authorize('update', $category);
            $category->update($attributes);
        } else {
            $this->authorize('create', MenuCategory::class);
            MenuCategory::create($attributes + ['sort_order' => $this->categories->count()]);
        }

        $this->showCategoryModal = false;
        unset($this->categories);
    }

    public function deleteCategory(int $id): void
    {
        $category = MenuCategory::findOrFail($id);
        $this->authorize('delete', $category);
        $category->delete();
        unset($this->categories);
    }

    public function newItem(int $categoryId): void
    {
        $this->authorize('create', MenuItem::class);
        $this->reset([
            'editingItemId', 'itemNameEn', 'itemNameHi', 'itemDescEn', 'itemDescHi',
            'itemVeg', 'variants', 'addons', 'editingCalories',
        ]);
        $this->itemPrice = '0';
        $this->itemAvailable = true;
        $this->localeTab = 'en';
        $this->itemCategoryId = $categoryId;
        $this->showItemModal = true;
    }

    public function editItem(int $id): void
    {
        $item = MenuItem::with('variants', 'addons')->findOrFail($id);
        $this->authorize('update', $item);

        $this->editingItemId = $item->id;
        $this->itemCategoryId = $item->category_id;
        $this->itemNameEn = $item->name['en'] ?? '';
        $this->itemNameHi = $item->name['hi'] ?? '';
        $this->itemDescEn = $item->description['en'] ?? '';
        $this->itemDescHi = $item->description['hi'] ?? '';
        $this->itemPrice = (string) $item->price;
        $this->itemVeg = $item->veg_flag;
        $this->itemAvailable = $item->is_available;
        $this->editingCalories = $item->calories;
        $this->variants = $item->variants->map(fn ($v) => [
            'name' => $v->name, 'price_delta' => (string) $v->price_delta,
        ])->all();
        $this->addons = $item->addons->map(fn ($a) => [
            'name' => $a->name, 'price' => (string) $a->price, 'max_qty' => (string) $a->max_qty,
        ])->all();
        $this->localeTab = 'en';
        $this->showItemModal = true;
    }

    public function saveItem(): void
    {
        $this->validate([
            'itemCategoryId' => ['required', 'integer'],
            'itemNameEn' => ['required', 'string', 'max:255'],
            'itemNameHi' => ['nullable', 'string', 'max:255'],
            'itemPrice' => ['required', 'numeric', 'min:0'],
            'variants.*.name' => ['required', 'string', 'max:255'],
            'variants.*.price_delta' => ['required', 'numeric'],
            'addons.*.name' => ['required', 'string', 'max:255'],
            'addons.*.price' => ['required', 'numeric', 'min:0'],
            'addons.*.max_qty' => ['required', 'integer', 'min:1'],
        ]);

        // Scoped find → the category must belong to this tenant.
        $category = MenuCategory::findOrFail($this->itemCategoryId);

        $description = array_filter(['en' => $this->itemDescEn, 'hi' => $this->itemDescHi], fn ($v) => $v !== '');

        $attributes = [
            'category_id' => $category->id,
            'name' => array_filter(['en' => $this->itemNameEn, 'hi' => $this->itemNameHi], fn ($v) => $v !== ''),
            'description' => $description ?: null,
            'price' => $this->itemPrice,
            'veg_flag' => $this->itemVeg,
            'is_available' => $this->itemAvailable,
        ];

        // Saving a description through the form is a human authoring it — mark it
        // Manual so a later AI job never overwrites it (guide Round 9 rule 3).
        if ($description !== []) {
            $attributes['description_source'] = ContentSource::Manual;
        }

        if ($this->editingItemId) {
            $item = MenuItem::findOrFail($this->editingItemId);
            $this->authorize('update', $item);
            $item->update($attributes);
        } else {
            $this->authorize('create', MenuItem::class);
            $item = MenuItem::create($attributes + ['sort_order' => $category->items()->count()]);
        }

        $item->variants()->delete();
        foreach (array_values($this->variants) as $index => $variant) {
            $item->variants()->create([
                'name' => $variant['name'],
                'price_delta' => $variant['price_delta'],
                'sort_order' => $index,
            ]);
        }

        $item->addons()->delete();
        foreach (array_values($this->addons) as $index => $addon) {
            $item->addons()->create([
                'name' => $addon['name'],
                'price' => $addon['price'],
                'max_qty' => $addon['max_qty'],
                'sort_order' => $index,
            ]);
        }

        $this->showItemModal = false;
        unset($this->categories);
    }

    public function deleteItem(int $id): void
    {
        $item = MenuItem::findOrFail($id);
        $this->authorize('delete', $item);
        $item->delete();
        unset($this->categories);
    }

    public function toggleAvailability(int $id): void
    {
        $item = MenuItem::findOrFail($id);
        $this->authorize('update', $item);
        $item->update(['is_available' => ! $item->is_available]);

        MenuAvailabilityChanged::dispatch($item);

        unset($this->categories);
    }

    /**
     * Kick off an AI enrichment (nutrition / description) for one item. Credits
     * are checked before dispatch; an exhausted plan surfaces an upgrade message.
     */
    public function enrich(int $id, string $feature, EnrichMenuItem $action): void
    {
        $item = MenuItem::findOrFail($id);
        $this->authorize('update', $item);

        try {
            $action->handle($item, AiFeature::from($feature));
            unset($this->categories); // pull the freshly-written value into the listing
            session()->flash('ai_status', '✨ Updated with AI.');
        } catch (AiCreditsExhaustedException $e) {
            $this->addError('ai', $e->getMessage());
        } catch (GeminiException $e) {
            $this->addError('ai', __('AI is unavailable right now — check the Gemini API key.'));
        }
    }

    /**
     * Generate description / nutrition for the item open in the edit modal, then
     * pull the fresh values back into the form so the owner sees them at once.
     */
    public function enrichEditing(string $feature, EnrichMenuItem $action): void
    {
        if (! $this->editingItemId) {
            return;
        }

        $item = MenuItem::findOrFail($this->editingItemId);
        $this->authorize('update', $item);

        try {
            $action->handle($item, AiFeature::from($feature));

            $fresh = $item->fresh();
            $this->itemDescEn = $fresh->description['en'] ?? $this->itemDescEn;
            $this->itemDescHi = $fresh->description['hi'] ?? $this->itemDescHi;
            $this->editingCalories = $fresh->calories;

            unset($this->categories);
        } catch (AiCreditsExhaustedException $e) {
            $this->addError('ai', $e->getMessage());
        } catch (GeminiException $e) {
            $this->addError('ai', __('AI is unavailable right now — check the Gemini API key.'));
        }
    }

    public function addVariant(): void
    {
        $this->variants[] = ['name' => '', 'price_delta' => '0'];
    }

    public function removeVariant(int $index): void
    {
        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    public function addAddon(): void
    {
        $this->addons[] = ['name' => '', 'price' => '0', 'max_qty' => '1'];
    }

    public function removeAddon(int $index): void
    {
        unset($this->addons[$index]);
        $this->addons = array_values($this->addons);
    }
}; ?>

<div class="flex flex-col gap-4">
    @if (session('ai_status'))
        <div class="alert alert-info py-2 text-sm">{{ session('ai_status') }}</div>
    @endif
    @error('ai')
        <div class="alert alert-warning py-2 text-sm">
            <span>{{ $message }}</span>
            <a href="{{ route('billing') }}" class="btn btn-xs">Upgrade</a>
        </div>
    @enderror

    <div class="flex items-center justify-between">
        <h2 class="font-display text-lg">Menu</h2>
        <button wire:click="newCategory" class="btn btn-primary btn-sm">Add category</button>
    </div>

    @forelse ($this->categories as $category)
        <div class="card bg-base-200" wire:key="cat-{{ $category->id }}">
            <div class="card-body gap-3 p-4">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-medium">{{ $category->translate('name') }}</span>
                        <span class="badge badge-ghost badge-sm">{{ $category->station->value }}</span>
                        @unless ($category->is_active)
                            <span class="badge badge-warning badge-sm">hidden</span>
                        @endunless
                    </div>
                    <div class="flex gap-1">
                        <button wire:click="newItem({{ $category->id }})" class="btn btn-ghost btn-xs">+ Item</button>
                        <button wire:click="editCategory({{ $category->id }})" class="btn btn-ghost btn-xs">Edit</button>
                        <button wire:click="deleteCategory({{ $category->id }})" class="btn btn-ghost btn-xs text-error">Delete</button>
                    </div>
                </div>

                @if ($category->items->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="table table-sm">
                            <tbody>
                                @foreach ($category->items as $item)
                                    <tr wire:key="item-{{ $item->id }}">
                                        <td>
                                            <span @class(['inline-block size-2 rounded-full', 'bg-success' => $item->veg_flag, 'bg-error' => ! $item->veg_flag])></span>
                                            {{ $item->translate('name') }}
                                        </td>
                                        <td class="text-right">₹{{ $item->priceFor() }}</td>
                                        <td class="max-w-xs">
                                            @if ($item->translate('description'))
                                                <div class="truncate text-xs opacity-60" title="{{ $item->translate('description') }}">{{ $item->translate('description') }}</div>
                                            @endif
                                            @if ($item->calories)
                                                <span class="badge badge-ghost badge-xs" title="AI-estimated · approximate values">{{ $item->calories }} kcal</span>
                                            @endif
                                        </td>
                                        <td class="w-44 text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <button wire:click="toggleAvailability({{ $item->id }})"
                                                    class="btn btn-xs {{ $item->is_available ? 'btn-success' : 'btn-error' }}">
                                                    {{ $item->is_available ? 'Available' : 'Sold out' }}
                                                </button>

                                                <div class="dropdown dropdown-end">
                                                    <div tabindex="0" role="button" class="btn btn-ghost btn-xs" title="AI assist">
                                                        <span wire:loading.remove wire:target="enrich({{ $item->id }}, 'estimate_nutrition'),enrich({{ $item->id }}, 'generate_description')">✨</span>
                                                        <span wire:loading wire:target="enrich({{ $item->id }}, 'estimate_nutrition'),enrich({{ $item->id }}, 'generate_description')" class="loading loading-spinner loading-xs"></span>
                                                    </div>
                                                    <ul tabindex="0" class="dropdown-content menu z-10 w-48 rounded-box border border-base-300 bg-base-100 p-2 shadow-lg">
                                                        <li><button wire:click="enrich({{ $item->id }}, 'generate_description')">✨ Write description</button></li>
                                                        <li><button wire:click="enrich({{ $item->id }}, 'estimate_nutrition')">✨ Estimate calories</button></li>
                                                    </ul>
                                                </div>

                                                <button wire:click="editItem({{ $item->id }})" class="btn btn-ghost btn-xs">Edit</button>
                                                <button wire:click="deleteItem({{ $item->id }})" class="btn btn-ghost btn-xs text-error">✕</button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-sm opacity-60">No items yet.</p>
                @endif
            </div>
        </div>
    @empty
        <div class="rounded-box bg-base-200 p-8 text-center opacity-70">
            No categories yet. Add your first one to start building the menu.
        </div>
    @endforelse

    {{-- Category modal --}}
    @if ($showCategoryModal)
        <div class="modal modal-open">
            <div class="modal-box">
                <h3 class="mb-4 font-medium">{{ $editingCategoryId ? 'Edit' : 'New' }} category</h3>

                <div class="flex flex-col gap-3">
                    <label class="flex flex-col gap-1">
                        <span class="text-sm">Name (EN)</span>
                        <input type="text" wire:model="catNameEn" class="input w-full">
                        @error('catNameEn') <span class="text-sm text-error">{{ $message }}</span> @enderror
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-sm">Name (HI)</span>
                        <input type="text" wire:model="catNameHi" class="input w-full">
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-sm">Station</span>
                        <select wire:model="catStation" class="select w-full">
                            <option value="kitchen">Kitchen</option>
                            <option value="bar">Bar</option>
                        </select>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2">
                        <input type="checkbox" wire:model="catActive" class="toggle toggle-sm">
                        <span class="text-sm">Active</span>
                    </label>
                </div>

                <div class="modal-action">
                    <button wire:click="$set('showCategoryModal', false)" class="btn btn-ghost">Cancel</button>
                    <button wire:click="saveCategory" class="btn btn-primary">Save</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Item modal --}}
    @if ($showItemModal)
        <div class="modal modal-open">
            <div class="modal-box max-w-xl">
                <h3 class="mb-4 font-medium">{{ $editingItemId ? 'Edit' : 'New' }} item</h3>

                <div class="tabs tabs-boxed mb-3 w-fit">
                    <button wire:click="$set('localeTab', 'en')" @class(['tab', 'tab-active' => $localeTab === 'en'])>EN</button>
                    <button wire:click="$set('localeTab', 'hi')" @class(['tab', 'tab-active' => $localeTab === 'hi'])>HI</button>
                </div>

                <div class="flex flex-col gap-3">
                    @if ($localeTab === 'en')
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Name (EN)</span>
                            <input type="text" wire:model="itemNameEn" class="input w-full">
                            @error('itemNameEn') <span class="text-sm text-error">{{ $message }}</span> @enderror
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Description (EN)</span>
                            <textarea wire:model="itemDescEn" class="textarea w-full"></textarea>
                        </label>
                    @else
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Name (HI)</span>
                            <input type="text" wire:model="itemNameHi" class="input w-full">
                        </label>
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Description (HI)</span>
                            <textarea wire:model="itemDescHi" class="textarea w-full"></textarea>
                        </label>
                    @endif

                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex flex-col gap-1">
                            <span class="text-sm">Price (₹)</span>
                            <input type="number" step="0.01" min="0" wire:model="itemPrice" class="input w-full">
                            @error('itemPrice') <span class="text-sm text-error">{{ $message }}</span> @enderror
                        </label>
                        <div class="flex items-end gap-4">
                            <label class="flex cursor-pointer items-center gap-2">
                                <input type="checkbox" wire:model="itemVeg" class="toggle toggle-success toggle-sm">
                                <span class="text-sm">Veg</span>
                            </label>
                            <label class="flex cursor-pointer items-center gap-2">
                                <input type="checkbox" wire:model="itemAvailable" class="toggle toggle-sm">
                                <span class="text-sm">Available</span>
                            </label>
                        </div>
                    </div>

                    {{-- Variants --}}
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium">Variants</span>
                            <button wire:click="addVariant" type="button" class="btn btn-ghost btn-xs">+ Add</button>
                        </div>
                        @foreach ($variants as $index => $variant)
                            <div class="flex items-center gap-2" wire:key="variant-{{ $index }}">
                                <input type="text" placeholder="Name" wire:model="variants.{{ $index }}.name" class="input input-sm flex-1">
                                <input type="number" step="0.01" placeholder="+₹" wire:model="variants.{{ $index }}.price_delta" class="input input-sm w-24">
                                <button wire:click="removeVariant({{ $index }})" type="button" class="btn btn-ghost btn-xs text-error">✕</button>
                            </div>
                        @endforeach
                    </div>

                    {{-- Add-ons --}}
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium">Add-ons</span>
                            <button wire:click="addAddon" type="button" class="btn btn-ghost btn-xs">+ Add</button>
                        </div>
                        @foreach ($addons as $index => $addon)
                            <div class="flex items-center gap-2" wire:key="addon-{{ $index }}">
                                <input type="text" placeholder="Name" wire:model="addons.{{ $index }}.name" class="input input-sm flex-1">
                                <input type="number" step="0.01" placeholder="₹" wire:model="addons.{{ $index }}.price" class="input input-sm w-20">
                                <input type="number" min="1" placeholder="max" wire:model="addons.{{ $index }}.max_qty" class="input input-sm w-16">
                                <button wire:click="removeAddon({{ $index }})" type="button" class="btn btn-ghost btn-xs text-error">✕</button>
                            </div>
                        @endforeach
                    </div>

                    {{-- AI assist --}}
                    @if ($editingItemId)
                        <div class="rounded-box border border-primary/20 bg-primary/5 p-3">
                            <div class="mb-2 flex items-center justify-between">
                                <span class="text-sm font-medium text-primary">✨ AI assist</span>
                                @if ($editingCalories)
                                    <span class="badge badge-ghost badge-sm" title="AI-estimated · approximate values">{{ $editingCalories }} kcal</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" wire:click="enrichEditing('generate_description')" class="btn btn-secondary btn-sm">
                                    <span wire:loading.remove wire:target="enrichEditing('generate_description')">Generate description</span>
                                    <span wire:loading wire:target="enrichEditing('generate_description')" class="loading loading-spinner loading-xs"></span>
                                </button>
                                <button type="button" wire:click="enrichEditing('estimate_nutrition')" class="btn btn-secondary btn-sm">
                                    <span wire:loading.remove wire:target="enrichEditing('estimate_nutrition')">Estimate calories</span>
                                    <span wire:loading wire:target="enrichEditing('estimate_nutrition')" class="loading loading-spinner loading-xs"></span>
                                </button>
                            </div>
                            @error('ai')<div class="mt-2 text-xs text-error">{{ $message }}</div>@enderror
                        </div>
                    @else
                        <p class="text-xs opacity-40">✨ Save the item first, then generate its description &amp; nutrition with AI.</p>
                    @endif
                </div>

                <div class="modal-action">
                    <button wire:click="$set('showItemModal', false)" class="btn btn-ghost">Cancel</button>
                    <button wire:click="saveItem" class="btn btn-primary">Save</button>
                </div>
            </div>
        </div>
    @endif
</div>

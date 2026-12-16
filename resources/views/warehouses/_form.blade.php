@csrf

<div class="grid gap-5 md:grid-cols-3">
    <x-form.input name="code" label="Code" :value="$warehouse->code" required maxlength="20" placeholder="e.g. PSY" />
    <div class="md:col-span-2">
        <x-form.input name="name" label="Name" :value="$warehouse->name" required maxlength="100" placeholder="e.g. Pasay Warehouse" />
    </div>
    <div class="md:col-span-3">
        <x-form.textarea name="address" label="Address" :value="$warehouse->address" rows="2" />
    </div>
    <div class="md:col-span-2">
        <x-form.input name="contact_person" label="Contact person" :value="$warehouse->contact_person" />
    </div>
    <x-form.input name="phone" label="Phone" :value="$warehouse->phone" />

    <div class="md:col-span-3 space-y-4">
        <x-form.toggle name="is_active" label="Active" :checked="$warehouse->is_active" hint="Inactive warehouses can't be picked for deliveries, returns or stock changes." />
        <x-form.toggle name="is_default" label="Default warehouse" :checked="$warehouse->is_default" hint="Picked first for new stock, deliveries and returns." />
    </div>
</div>

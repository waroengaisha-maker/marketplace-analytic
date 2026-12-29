<script setup lang="ts">
import PageHeader from '@/Components/PageHeader.vue'
import { useEcho } from '@laravel/echo-vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import Button from 'primevue/button'
import Card from 'primevue/card'
import Dialog from 'primevue/dialog'
import Message from 'primevue/message'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AppAlert from '../../Components/AppAlert.vue'
import FeedbackMessage from '../../Components/FeedbackMessage.vue'
import ImportStatusCard from '../../Components/Imports/ImportStatusCard.vue'

type ImportStatus = 'queued' | 'processing' | 'completed' | 'failed'
type ReportField = 'order_report' | 'income_report'
type ImportOperation = { id: number; status: ImportStatus; orders: number; income: number; currentFile?: string | null; currentPhase?: string | null; orderDateFrom?: string | null; orderDateTo?: string | null; incomeDateFrom?: string | null; incomeDateTo?: string | null; error?: string | null }
type Flash = { success?: string; error?: string; import_operation_id?: number }
type PageProps = { auth: { user: { id: number } }; flash?: Flash; activeOperation?: ImportOperation | null }

const page = usePage<PageProps>()
const form = useForm<{ order_report: File | null; income_report: File | null }>({
    order_report: null,
    income_report: null,
})
const clientErrors = ref<Record<ReportField, string>>({ order_report: '', income_report: '' })
const orderFileInput = ref<HTMLInputElement | null>(null)
const incomeFileInput = ref<HTMLInputElement | null>(null)
const importStatus = ref<ImportOperation | null>(page.props.activeOperation ?? null)
const trackedOperationId = ref<number | null>(page.props.flash?.import_operation_id ?? page.props.activeOperation?.id ?? null)
const optimisticOperationId = 0
const exportGuideVisible = ref(false)

const selectedCount = computed(() => Number(!!form.order_report) + Number(!!form.income_report))
const selectedFileTypes = computed(() => [
    form.order_report ? 'Order' : null,
    form.income_report ? 'Income' : null,
].filter((value): value is string => value !== null))
const isImportBusy = computed(() => form.processing || ['queued', 'processing'].includes(importStatus.value?.status ?? ''))
const submitLabel = computed(() => {
    if (form.processing) return 'Importing...'
    if (selectedCount.value === 2) return 'Import All'
    if (form.order_report) return 'Import Order'
    if (form.income_report) return 'Import Income'
    return 'Import files'
})

function validateFile(field: ReportField, file: File | null): boolean {
    clientErrors.value[field] = file === null
        ? ''
        : !/\.(xlsx|xls)$/i.test(file.name)
            ? 'File must be in XLSX or XLS format.'
            : file.size > 50 * 1024 * 1024
                ? 'File size must not exceed 50 MB.'
                : ''

    return !clientErrors.value[field]
}

function openFilePicker(field: ReportField) {
    const input = field === 'order_report' ? orderFileInput.value : incomeFileInput.value
    input?.click()
}

function handleFileChange(field: ReportField, event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0] ?? null

    form[field] = file
    form.clearErrors(field)
    validateFile(field, file)
}

function resetSelectedFiles() {
    form.order_report = null
    form.income_report = null
    clientErrors.value.order_report = ''
    clientErrors.value.income_report = ''
    form.clearErrors('order_report', 'income_report')

    if (orderFileInput.value) orderFileInput.value.value = ''
    if (incomeFileInput.value) incomeFileInput.value.value = ''
}

function preventNavigationDuringImport(event: MouseEvent) {
    if (!isImportBusy.value) return

    const target = event.target
    if (!(target instanceof Element)) return

    const link = target.closest('a')
    if (link && !link.closest('.p-dialog')) {
        event.preventDefault()
        event.stopPropagation()
    }
}

function submit() {
    const orderValid = validateFile('order_report', form.order_report)
    const incomeValid = validateFile('income_report', form.income_report)

    if (!form.order_report && !form.income_report) return
    if (!orderValid || !incomeValid) return

    importStatus.value = {
        id: optimisticOperationId,
        status: 'queued',
        orders: 0,
        income: 0,
    }
    trackedOperationId.value = null

    form.post('/imports/upload', {
        forceFormData: true,
        onSuccess: (page) => {
            const operationId = (page.props.flash as Flash | undefined)?.import_operation_id

            if (operationId) {
                trackedOperationId.value = operationId
                void loadImportStatus(operationId)
            }
        },
        onError: (errors) => {
            const validationMessage = Object.values(errors).find(
                (message): message is string => typeof message === 'string' && message.trim() !== '',
            )

            // Validation can fail before the backend creates an import operation.
            // Keep the optimistic dialog and represent that failure locally.
            importStatus.value = {
                id: optimisticOperationId,
                status: 'failed',
                orders: 0,
                income: 0,
                error: validationMessage ?? 'Import failed. Check the file and try again.',
            }
            trackedOperationId.value = null

            // The same backend message is shown in the status dialog, not again
            // beneath the file picker.
            form.clearErrors()
        },
    })
}

async function loadImportStatus(id: number) {
    try {
        const response = await fetch(`/imports/upload/${id}/status`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })

        if (!response.ok) return

        importStatus.value = await response.json() as ImportOperation
    } catch {
        // Initial snapshot failures must not be presented as import failures.
    }
}

const userId = page.props.auth.user.id

useEcho(
    `imports.${userId}`,
    '.ImportStatusUpdated',
    (event: ImportOperation) => {
        if (event.id === trackedOperationId.value) {
            importStatus.value = event
        }
    },
)

function resetImportStatus() {
    importStatus.value = null
    trackedOperationId.value = null
}

watch(
    () => [page.props.activeOperation, page.props.flash?.import_operation_id] as const,
    ([operation, flashOperationId]) => {
        if (operation) {
            trackedOperationId.value = operation.id
            importStatus.value = operation
            return
        }

        if (flashOperationId) {
            trackedOperationId.value = flashOperationId
            void loadImportStatus(flashOperationId)
            return
        }

        // Do not clear the optimistic dialog just because an intermediate Inertia
        // props update has no operation ID yet. Validation errors are handled by
        // the form's onError callback; successful submissions replace this state
        // when the operation ID or operation snapshot arrives.
    },
    { immediate: true },
)

onMounted(() => {
    document.addEventListener('click', preventNavigationDuringImport, true)
})

onBeforeUnmount(() => {
    document.removeEventListener('click', preventNavigationDuringImport, true)
})
</script>

<template>
    <Head title="Files" />
    <div class="flex w-full min-w-0 flex-col gap-6" :aria-busy="isImportBusy">
        <PageHeader
            section="Imports"
            title="Files"
            description="Select Order or Income files to validate and import marketplace data."
        >
            <template #actions>
                <Button
                    type="button"
                    icon="pi pi-question-circle"
                    label="How to get the files"
                    severity="secondary"
                    outlined
                    @click="exportGuideVisible = true"
                />
            </template>
        </PageHeader>
        <AppAlert type="error" :message="page.props.flash?.error" />

        <Dialog
            v-model:visible="exportGuideVisible"
            modal
            :closable="false"
            dismissable-mask
            :style="{ width: 'min(640px, calc(100vw - 2rem))' }"
        >
            <div class="flex flex-col gap-5 text-sm">
                <section>
                    <h2 class="mb-2 text-base font-semibold">Order file</h2>
                    <ol class="m-0 list-decimal space-y-1 pl-5">
                        <li>Open Shopee Seller Centre and sign in to your shop.</li>
                        <li>Open <strong>Orders</strong> or <strong>My Orders</strong>.</li>
                        <li>Select the required date range and choose <strong>Export</strong> or <strong>Download</strong>.</li>
                    </ol>
                </section>
                <section>
                    <h2 class="mb-2 text-base font-semibold">Income file</h2>
                    <ol class="m-0 list-decimal space-y-1 pl-5">
                        <li>Open <strong>Finance</strong> → <strong>My Income</strong>.</li>
                        <li>Select the <strong>Released</strong> tab.</li>
                        <li>Choose the date range and export the income file.</li>
                    </ol>
                </section>
                <Message severity="info" :closable="false">
                    Order dates are based on when an order was placed. Income dates are based on when funds were released, so the two date ranges may differ.
                </Message>
            </div>
            <template #footer>
                <Button
                    type="button"
                    label="Close"
                    severity="success"
                    icon="pi pi-check"
                    @click="exportGuideVisible = false"
                />
            </template>
        </Dialog>

        <Card>
            <template #content>
                <div class="flex flex-col gap-5">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="flex min-w-0 flex-col gap-2">
                            <span class="font-medium">Order <span class="text-sm font-normal text-color-secondary">(optional)</span></span>
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="relative inline-flex">
                                    <input
                                        id="order-report"
                                        ref="orderFileInput"
                                        type="file"
                                        class="sr-only"
                                        accept=".xlsx,.xls"
                                        :disabled="form.processing"
                                        @change="handleFileChange('order_report', $event)"
                                    />
                                    <Button
                                        type="button"
                                        icon="pi pi-file-excel"
                                        label="Choose file"
                                        :disabled="form.processing"
                                        aria-controls="order-report"
                                        @click="openFilePicker('order_report')"
                                    />
                                </div>
                                <span v-if="form.order_report" class="min-w-0 max-w-full truncate text-sm text-color-secondary">
                                    {{ form.order_report.name }}
                                </span>
                                <span v-else class="text-sm text-color-secondary">XLSX/XLS, maximum 50 MB</span>
                            </div>
                            <FeedbackMessage
                                v-if="clientErrors.order_report"
                                class="mt-1"
                                severity="error"
                                :message="clientErrors.order_report"
                            />
                            <small v-else-if="form.order_report" class="text-color-secondary">File selected. The file type will be verified during import.</small>
                            <small v-if="form.errors.order_report" class="p-error block">{{ form.errors.order_report }}</small>
                        </div>

                        <div class="flex min-w-0 flex-col gap-2">
                            <span class="font-medium">Income <span class="text-sm font-normal text-color-secondary">(optional)</span></span>
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="relative inline-flex">
                                    <input
                                        id="income-report"
                                        ref="incomeFileInput"
                                        type="file"
                                        class="sr-only"
                                        accept=".xlsx,.xls"
                                        :disabled="form.processing"
                                        @change="handleFileChange('income_report', $event)"
                                    />
                                    <Button
                                        type="button"
                                        icon="pi pi-file-excel"
                                        label="Choose file"
                                        :disabled="form.processing"
                                        aria-controls="income-report"
                                        @click="openFilePicker('income_report')"
                                    />
                                </div>
                                <span v-if="form.income_report" class="min-w-0 max-w-full truncate text-sm text-color-secondary">
                                    {{ form.income_report.name }}
                                </span>
                                <span v-else class="text-sm text-color-secondary">XLSX/XLS, maximum 50 MB</span>
                            </div>
                            <FeedbackMessage
                                v-if="clientErrors.income_report"
                                class="mt-1"
                                severity="error"
                                :message="clientErrors.income_report"
                            />
                            <small v-else-if="form.income_report" class="text-color-secondary">File selected. The file type will be verified during import.</small>
                            <small v-if="form.errors.income_report" class="p-error block">{{ form.errors.income_report }}</small>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <div class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                icon="pi pi-upload"
                                :label="submitLabel"
                                :loading="form.processing"
                                :disabled="selectedCount === 0 || !!clientErrors.order_report || !!clientErrors.income_report"
                                @click="submit"
                            />
                            <Button
                                type="button"
                                icon="pi pi-refresh"
                                label="Reset files"
                                severity="secondary"
                                outlined
                                :disabled="form.processing || selectedCount === 0"
                                @click="resetSelectedFiles"
                            />
                        </div>
                    </div>
                </div>
            </template>
        </Card>

        <ImportStatusCard
            v-if="importStatus"
            :operation="importStatus"
            :file-types="selectedFileTypes"
            @dismiss="resetImportStatus"
        />
    </div>
</template>

export function snpPerekamanForm(endpoints, previous) {
    const emails = previous.recipients.length ? previous.recipients : [''];
    let nextRecipientId = emails.length;
    let deadlineRequest;

    return {
        notify: previous.notify,
        recipients: emails.map((email, id) => ({ id, email })),
        emailOptions: null,
        loadingOptions: false,
        deadline: '',
        deadlineError: false,
        saving: false,

        init() {
            this.previewDeadline(previous.date);
            this.loadEmailOptions();
        },

        addRecipient() {
            this.recipients.push({ id: nextRecipientId++, email: '' });
        },

        async loadEmailOptions() {
            if (!this.notify || this.emailOptions !== null || this.loadingOptions) return;
            this.loadingOptions = true;

            try {
                const response = await fetch(endpoints.emails, { headers: { Accept: 'application/json' } });
                if (response.ok) this.emailOptions = await response.json();
            } catch {
                // Alamat tetap dapat diisi langsung saat saran tidak tersedia.
            } finally {
                this.loadingOptions = false;
            }
        },

        async previewDeadline(date) {
            deadlineRequest?.abort();
            this.deadline = '';
            this.deadlineError = false;
            if (!date) return;

            const controller = new AbortController();
            deadlineRequest = controller;
            const url = new URL(endpoints.deadline);
            url.searchParams.set('tanggal_surat', date);
            this.deadline = 'Menghitung tenggat…';

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                const data = await response.json();
                if (controller.signal.aborted) return;

                this.deadline = response.ok ? data.deadline : (data.errors?.tanggal_surat?.[0] ?? 'Tenggat belum dapat ditampilkan.');
                this.deadlineError = !response.ok;
            } catch {
                if (controller.signal.aborted) return;

                this.deadline = 'Tenggat belum dapat ditampilkan.';
                this.deadlineError = true;
            }
        },
    };
}

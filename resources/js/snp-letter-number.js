export function snpLetterNumber(checkUrl, archive = null, initialError = '') {
    return {
        numberError: initialError,
        checkVersion: 0,

        init() {
            if (this.numberError) {
                this.$nextTick(() => this.showNumberError(this.$refs.letterNumber, this.numberError));
            }
        },

        showNumberError(input, message) {
            this.numberError = message;
            input.setCustomValidity(message);
        },

        editNumber(input) {
            this.checkVersion++;
            this.showNumberError(input, '');
        },

        async checkNumber(input) {
            const number = input.value.trim();
            if (!number) return;

            const version = ++this.checkVersion;
            try {
                const response = await fetch(checkUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    },
                    body: JSON.stringify({ nomor_surat: number, arsip: archive }),
                });
                if (!response.ok) return;

                const result = await response.json();
                if (version === this.checkVersion && number === input.value.trim()) {
                    this.showNumberError(input, result.message ?? '');
                }
            } catch {
                // The save request validates the number even if the field check is unavailable.
            }
        },
    };
}

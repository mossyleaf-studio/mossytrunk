interface TurboFormSubmission {
    formElement: HTMLFormElement;
    fetchRequest: { headers: Record<string, string> };
}

interface DocumentEventMap {
    'turbo:before-render': CustomEvent<{ newBody: HTMLElement; resume: () => void }>;
    'turbo:submit-start': CustomEvent<{ formSubmission: TurboFormSubmission }>;
    'turbo:submit-end': CustomEvent<{ formSubmission: TurboFormSubmission }>;
    'vue:before-mount': CustomEvent<{ app: import('vue').App }>;
}

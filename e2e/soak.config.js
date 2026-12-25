import config from './playwright.config.ts';

export default {
    ...config,
    testDir: './soak',
    timeout: 0,
    use: { ...config.use, trace: 'off' },
};

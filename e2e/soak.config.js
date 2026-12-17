import config from './playwright.config.js';

export default {
    ...config,
    testDir: './soak',
    timeout: 0,
    use: { ...config.use, trace: 'off' },
};

import '@testing-library/jest-dom/vitest';

import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

// Testing Library tidak membersihkan dirinya sendiri tanpa `globals: true`.
// Tanpa ini, komponen dari tes sebelumnya masih menempel di document dan
// query seperti getByText menemukan lebih dari satu hasil.
afterEach(() => {
    cleanup();
});

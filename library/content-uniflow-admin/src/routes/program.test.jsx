import React from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { createStore, combineReducers, applyMiddleware } from 'redux';
import { Provider } from 'react-redux';
import { thunk } from 'redux-thunk';
import { MemoryRouter, Routes } from 'react-router-dom';
import program from '../reducers/program';
import routes from './program';

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

function open(path) {
  const store = createStore(combineReducers({ program }), applyMiddleware(thunk));
  render(<Provider store={store}><MemoryRouter initialEntries={[path]}><Routes>{routes}</Routes></MemoryRouter></Provider>);
}

it('keeps entered data after validation and opens the returned resource after creation', async () => {
  const item = { '@id': '/api/programs/17', title: 'Saved', public: true };
  const request = vi.fn()
    .mockResolvedValueOnce(Response.json({ violations: [{ propertyPath: 'title', message: 'Already used' }] }, { status: 422 }))
    .mockResolvedValueOnce(Response.json(item))
    .mockResolvedValueOnce(Response.json(item));
  vi.stubGlobal('fetch', request);
  open('/programs/create');
  const title = screen.getByLabelText('title');
  fireEvent.change(title, { target: { value: 'Draft' } });
  fireEvent.click(screen.getByLabelText('public'));
  fireEvent.click(screen.getByText('Submit'));
  await screen.findByText('Already used');
  expect(title).toHaveValue('Draft');
  fireEvent.change(title, { target: { value: 'Saved' } });
  fireEvent.click(screen.getByText('Submit'));
  await screen.findByText('Edit /api/programs/17');
  expect(JSON.parse(request.mock.calls[1][1].body)).toMatchObject({ title: 'Saved', public: true });
  expect(request.mock.calls[2][0].pathname).toBe(item['@id']);
});

it('loads an encoded pagination URL and keeps links rooted at programs', async () => {
  const request = vi.fn().mockResolvedValue(Response.json({ 'hydra:member': [], 'hydra:view': {
    'hydra:first': '/api/programs?page=1', 'hydra:previous': '/api/programs?page=1', 'hydra:next': '/api/programs?page=3'
  }}));
  vi.stubGlobal('fetch', request);
  open('/programs/' + encodeURIComponent('/api/programs?page=2'));
  expect(await screen.findByText(/Next/)).toHaveAttribute('href', '/programs/%2Fapi%2Fprograms%3Fpage%3D3');
  expect(request.mock.calls[0][0].search).toBe('?page=2');
});

import React from 'react';
import { Route, useParams } from 'react-router-dom';
import { List, Create, Update, Show } from '../components/program';

function ProgramRoute({ view: View }) {
  const { id, page } = useParams();
  return <View key={id} id={id} page={page} />;
}

export default (
  <Route path="programs">
    <Route index element={<List />} />
    <Route path="create" element={<Create />} />
    <Route path="edit/:id" element={<ProgramRoute view={Update} />} />
    <Route path="show/:id" element={<ProgramRoute view={Show} />} />
    <Route path=":page" element={<ProgramRoute view={List} />} />
  </Route>
);

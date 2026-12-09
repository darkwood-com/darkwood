import 'reflect-metadata';
import * as express from 'express';
import config from './config';
import { database, server } from './loaders';

export default async function app(): Promise<express.Application> {
  const PORT = config.get('port');

  await database();
  
  const app = express();
  await server(app, express.static('./public'));

  return new Promise<express.Application>((resolve, reject) => {
    const listener = app.listen(PORT, () => {
      listener.off('error', reject);
      resolve(app);
    });
    listener.once('error', reject);
  });
}

import * as express from 'express';
import config from './config';

export default async function server() {
  const PORT = config.get('port');

  const app = express();
  app.use('/', express.static('./public'));

  return new Promise<express.Application>((resolve, reject) => {
    const listener = app.listen(PORT, () => {
      listener.off('error', reject);
      resolve(app);
    });
    listener.once('error', reject);
  });
}

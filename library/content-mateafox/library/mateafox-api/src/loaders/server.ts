import {NextFunction, Request, Response} from "express";
import { isCelebrateError } from 'celebrate';
import cors from 'cors';
import express from 'express';
import helmet from 'helmet';
import routes from '../api/routes';
import config from '../config';

export default (app: express.Application, staticMiddleware: any) => {
  // Only accept forwarded client addresses from known reverse proxies.
  app.set('trust proxy', process.env.TRUSTED_PROXIES || 'loopback');
  app.use(cors({
    "origin": config.get('corsAllowOrigin')
  }));
  app.use(helmet());
  app.use(express.json());

  app.use('/api', routes);
  app.use('/', staticMiddleware);

  /// catch 404 and forward to error handler
  app.use((req, res, next) => {
    const error: any = new Error('Not Found');
    error['status'] = 404;
    next(error);
  });

  /// error handlers
  app.use((err: any, req: Request<Record<string, string>>, res: Response, next: NextFunction) => {
    /**
     * Handle 401 thrown by express-jwt library
     */
    if (err.name === 'UnauthorizedError') {
      return res
        .status(err.status)
        .send({ message: err.message })
        .end();
    }

    /**
     * Handle validation error thrown by Celebrate + Joi
     */
    if (isCelebrateError(err)) {
      return res
        .status(422)
        .send({ error: Array.from(err.details.values()).flatMap(validation => validation.details) })
        .end();
    }
    return next(err);
  });

  app.use((err: any, req: Request<Record<string, string>>, res: Response, next: NextFunction) => {
    res.status(err.status || 500);
    res.json({
      errors: {
        message: err.message,
      },
    });
  });
};

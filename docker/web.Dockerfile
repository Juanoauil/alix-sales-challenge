FROM node:22-alpine

ENV NODE_ENV=development

RUN apk add --no-cache bash

RUN corepack enable && corepack prepare pnpm@11.1.1 --activate

WORKDIR /app

COPY apps/web/package.json apps/web/pnpm-lock.yaml /app/

RUN pnpm install --frozen-lockfile --ignore-scripts

COPY apps/web /app

EXPOSE 5173

CMD ["node_modules/.bin/vite", "--host", "0.0.0.0"]

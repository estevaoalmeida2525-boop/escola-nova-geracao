-- Executar uma vez numa base de dados já existente.
ALTER TABLE matriculas
    ADD COLUMN numero_consulta VARCHAR(32) DEFAULT NULL AFTER id,
    ADD COLUMN codigo_consulta_hash VARCHAR(255) DEFAULT NULL AFTER numero_consulta,
    ADD UNIQUE INDEX uq_matriculas_numero_consulta (numero_consulta);

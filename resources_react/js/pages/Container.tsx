import { RootContainer } from '@creopse/react'
import React from 'react'

const Container: React.FC = () => {
  const { initializeData } = useDataloader()

  useEffect(() => {
    initializeData()
  }, [initializeData])

  return <RootContainer mainLandmark />
}

export default Container
